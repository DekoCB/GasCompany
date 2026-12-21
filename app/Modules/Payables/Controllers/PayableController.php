<?php

declare(strict_types=1);

namespace App\Modules\Payables\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payables\Models\SupplierPayment;
use App\Modules\Payables\Services\PayableService;
use App\Modules\Purchases\Models\Purchase;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PayableController extends Controller
{
    public function __construct(private readonly PayableService $payables) {}

    public function index(): Response
    {
        $today = now()->toDateString();

        $rows = DB::table('purchases as p')->join('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->where('p.status', Purchase::RECEIVED)->where('p.payment_type', 'credit')->whereColumn('p.paid_amount', '<', 'p.total')
            ->orderBy('p.due_date')->orderBy('p.id')
            ->get(['p.id', 'p.number', 'p.purchase_date', 'p.due_date', 'p.total', 'p.paid_amount', 's.name as supplier'])
            ->map(fn ($r) => [
                'id' => $r->id, 'number' => $r->number, 'supplier' => $r->supplier, 'date' => substr((string) $r->purchase_date, 0, 10),
                'due_date' => $r->due_date ? substr((string) $r->due_date, 0, 10) : null, 'total' => $r->total,
                'balance' => bcsub((string) $r->total, (string) $r->paid_amount, 2),
                'overdue' => $r->due_date !== null && substr((string) $r->due_date, 0, 10) < $today,
            ]);

        $payments = DB::table('supplier_payments as sp')->join('purchases as p', 'p.id', '=', 'sp.purchase_id')->join('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->orderByDesc('sp.id')->limit(30)
            ->get(['sp.id', 'sp.payment_date', 'sp.amount', 'sp.method', 'sp.reference', 'sp.status', 'p.number', 's.name as supplier'])
            ->map(fn ($r) => [
                'id' => $r->id, 'date' => substr((string) $r->payment_date, 0, 10), 'number' => $r->number, 'supplier' => $r->supplier, 'amount' => $r->amount,
                'method' => SupplierPayment::METHODS[$r->method] ?? $r->method, 'reference' => $r->reference, 'status' => $r->status,
            ]);

        $sum = fn ($c) => $c->reduce(fn (string $s, array $r) => bcadd($s, $r['balance'], 2), '0.00');

        return Inertia::render('Payables/Index', [
            'rows' => $rows,
            'payments' => $payments,
            'summary' => ['pending' => $sum($rows), 'overdue' => $sum($rows->where('overdue', true))],
            'methods' => collect(SupplierPayment::METHODS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    public function store(Request $request, Purchase $purchase): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'method' => ['required', Rule::in(array_keys(SupplierPayment::METHODS))],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:60'],
        ], [], ['amount' => 'monto', 'method' => 'medio de pago', 'payment_date' => 'fecha', 'reference' => 'referencia']);

        try {
            $this->payables->pay($purchase, $data, $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return back()->with('success', 'Pago registrado.');
    }

    public function annul(Request $request, SupplierPayment $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], [], ['reason' => 'motivo']);

        try {
            $this->payables->annul($payment, $data['reason'], $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        return back()->with('success', 'Pago anulado.');
    }
}
