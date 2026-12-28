<?php

declare(strict_types=1);

namespace App\Modules\Sales\Controllers;

use App\Http\Controllers\Controller;
use App\Models\SystemParameter;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InsufficientStockException;
use App\Modules\Products\Models\Product;
use App\Modules\Sales\Models\Installment;
use App\Modules\Sales\Models\Sale;
use App\Modules\Sales\Requests\SaveSaleRequest;
use App\Modules\Sales\Services\CreditLimitExceededException;
use App\Modules\Sales\Services\SaleService;
use App\Shared\Support\DataTable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function __construct(private readonly SaleService $sales) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $type = (string) $request->query('payment_type', '');

        $query = Sale::query()
            ->join('customers', 'customers.id', '=', 'sales.customer_id')
            ->select(['sales.id', 'sales.number', 'sales.sale_date', 'sales.payment_type', 'sales.status', 'sales.total', 'customers.name as customer_name'])
            ->selectRaw('(select coalesce(sum(i.paid_amount), 0) from installments i where i.sale_id = sales.id) as installments_paid')
            ->selectRaw('(select coalesce(sum(si.kilos), 0) from sale_items si where si.sale_id = sales.id) as kilos')
            ->when(in_array($status, [Sale::COMPLETED, Sale::ANNULLED], true), fn ($q) => $q->where('sales.status', $status))
            ->when(in_array($type, [Sale::CASH, Sale::CREDIT], true), fn ($q) => $q->where('sales.payment_type', $type));

        $list = DataTable::paginate(
            $request,
            $query,
            searchable: ['sales.number', 'customers.name', 'customers.document_number'],
            sortable: ['sales.id', 'sales.sale_date', 'sales.total', 'customers.name', 'sales.status'],
            defaultSort: ['sort' => 'sales.id', 'direction' => 'desc'],
        )->through(function ($s) {
            [$paid, $balance] = $this->paymentStatus($s->status, $s->payment_type, (string) $s->total, (string) $s->installments_paid);

            return [
                'id' => $s->id,
                'number' => $s->number,
                'date' => $s->sale_date->toDateString(),
                'customer' => $s->customer_name,
                'payment_type' => $s->payment_type,
                'status' => $s->status,
                'total' => $s->total,
                'kilos' => $s->kilos,
                'paid' => $paid,
                'balance' => $balance,
            ];
        });

        return Inertia::render('Sales/Index', [
            'sales' => $list,
            'filters' => [
                ...DataTable::state($request, 'sales.id', 'desc'),
                'status' => in_array($status, [Sale::COMPLETED, Sale::ANNULLED], true) ? $status : '',
                'payment_type' => in_array($type, [Sale::CASH, Sale::CREDIT], true) ? $type : '',
            ],
        ]);
    }

    /**
     * Pagado y saldo de una venta: al contado ya está pagada; a crédito se suma lo cobrado en las cuotas.
     *
     * @return array{0: string|null, 1: string|null} null en ventas anuladas.
     */
    private function paymentStatus(string $status, string $type, string $total, string $installmentsPaid): array
    {
        if ($status === Sale::ANNULLED) {
            return [null, null];
        }
        $paid = $type === Sale::CASH ? $total : $installmentsPaid;

        return [bcadd($paid, '0', 2), bcsub($total, $paid, 2)];
    }

    public function create(Request $request): Response
    {
        $allowExceed = (bool) SystemParameter::value('credit.allow_exceed_limit_with_approval', true);

        return Inertia::render('Sales/Form', [
            'suggested_number' => SaleService::nextNumber(),
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->limit(1000)
                ->get(['id', 'name', 'document_number', 'credit_limit', 'price_tier', 'price_per_kg'])
                ->map(fn (Customer $c) => [
                    'id' => $c->id,
                    'label' => "{$c->name} · {$c->document_number}",
                    'credit_limit' => $c->credit_limit,
                    'price_tier' => $c->price_tier,
                    'price_per_kg' => $c->price_per_kg,
                    'outstanding' => SaleService::outstandingBalance($c->id),
                ]),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->where('is_active', true)->with('unit:id,code')->orderBy('name')->limit(1000)
                ->get(['id', 'sku', 'name', 'unit_id', 'sale_price', 'wholesale_price', 'is_inventoried', 'weight_kg'])
                ->map(fn (Product $p) => [
                    'id' => $p->id,
                    'label' => "{$p->sku} · {$p->name}",
                    'unit' => $p->unit->code,
                    'price' => $p->sale_price,
                    'wholesale_price' => $p->wholesale_price,
                    'is_inventoried' => $p->is_inventoried,
                    'weight_kg' => $p->weight_kg,
                ]),
            'credit' => [
                'max_installments' => (int) SystemParameter::value('credit.max_installments', 12),
                'default_interval_days' => (int) SystemParameter::value('credit.default_interval_days', 30),
                'can_override' => $allowExceed && $request->user()->can('credits.approve'),
            ],
        ]);
    }

    public function store(SaveSaleRequest $request): RedirectResponse
    {
        try {
            $sale = $this->sales->create($request->validated(), $request->user(), $request->boolean('limit_override'));
        } catch (CreditLimitExceededException $e) {
            throw ValidationException::withMessages(['credit' => $e->getMessage()]);
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages(['items' => $e->getMessage()]);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['sale' => $e->getMessage()]);
        }

        return redirect()->route('sales.show', $sale)->with('success', "Venta {$sale->number} registrada.");
    }

    public function show(Sale $sale): Response
    {
        $sale->load(['customer:id,name,document_type,document_number', 'warehouse:id,name', 'creator:id,name', 'items.product:id,sku,name,unit_id', 'items.product.unit:id,code', 'installments']);

        $today = now()->toDateString();
        [$paid, $balance] = $this->paymentStatus($sale->status, $sale->payment_type, (string) $sale->total, (string) $sale->installments->sum('paid_amount'));

        return Inertia::render('Sales/Show', [
            'sale' => [
                'id' => $sale->id,
                'number' => $sale->number,
                'plate' => $sale->plate,
                'pay_cash' => $sale->pay_cash,
                'pay_bank' => $sale->pay_bank,
                'pay_fise' => $sale->pay_fise,
                'status' => $sale->status,
                'payment_type' => $sale->payment_type,
                'date' => $sale->sale_date->toDateString(),
                'customer' => $sale->customer->name,
                'customer_document' => $sale->customer->document_type.' '.$sale->customer->document_number,
                'warehouse' => $sale->warehouse->name,
                'notes' => $sale->notes,
                'total' => $sale->total,
                'paid' => $paid,
                'balance' => $balance,
                'kilos' => number_format((float) $sale->items->sum('kilos'), 3, '.', ''),
                'limit_override' => $sale->limit_override,
                'created_by' => $sale->creator?->name,
                'annulled_at' => $sale->annulled_at?->toIso8601String(),
                'annul_reason' => $sale->annul_reason,
                'items' => $sale->items->map(fn ($i) => [
                    'id' => $i->id,
                    'sku' => $i->product->sku,
                    'name' => $i->product->name,
                    'unit' => $i->product->unit->code,
                    'quantity' => $i->quantity,
                    'kilos' => $i->kilos,
                    'unit_price' => $i->unit_price,
                    'line_total' => $i->line_total,
                ]),
                'installments' => $sale->installments->map(fn (Installment $i) => [
                    'id' => $i->id,
                    'number' => $i->number,
                    'due_date' => $i->due_date->toDateString(),
                    'amount' => $i->amount,
                    'paid_amount' => $i->paid_amount,
                    'pending' => $i->pending(),
                    'state' => bccomp($i->pending(), '0', 2) === 0 ? 'paid' : ($i->due_date->toDateString() < $today ? 'overdue' : 'pending'),
                ]),
            ],
        ]);
    }

    public function renumber(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate(['number' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\/\.]+$/']], ['number.regex' => 'Usa solo letras, números, guion, barra o punto.'], ['number' => 'número de comprobante']);

        try {
            $this->sales->renumber($sale, $data['number'], $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['number' => $e->getMessage()]);
        }

        return back()->with('success', "Comprobante actualizado: {$sale->number}.");
    }

    public function annul(Request $request, Sale $sale): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], [], ['reason' => 'motivo']);

        try {
            $this->sales->annul($sale, $data['reason'], $request->user());
        } catch (InsufficientStockException|DomainException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        return back()->with('success', "Venta {$sale->number} anulada.");
    }
}
