<?php

declare(strict_types=1);

namespace App\Modules\CashRegister\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CashRegister\Models\CashMovement;
use App\Modules\CashRegister\Models\CashSession;
use App\Modules\CashRegister\Services\CashService;
use App\Modules\Orders\Models\Order;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CashController extends Controller
{
    public function __construct(private readonly CashService $cash) {}

    public function index(Request $request): Response
    {
        $current = $this->cash->current();

        $history = CashSession::query()->where('status', CashSession::CLOSED)->latest('closed_at')->limit(20)->get()
            ->map(fn (CashSession $s) => [
                'id' => $s->id, 'opened_at' => $s->opened_at->toIso8601String(), 'closed_at' => $s->closed_at?->toIso8601String(),
                'opening' => $s->opening_amount, 'expected' => $s->expected_amount, 'counted' => $s->counted_amount, 'difference' => $s->difference,
            ]);

        // Pedidos armados por almacén que esperan cobro (se refrescan solos en la pantalla).
        $pendingOrders = $request->user()?->can('orders.charge')
            ? Order::query()->where('status', Order::PENDING)->with(['customer:id,name', 'creator:id,name', 'items.product:id,name,weight_kg'])->oldest('id')->limit(50)->get()
                ->map(fn (Order $o) => [
                    'id' => $o->id, 'number' => $o->number, 'customer' => $o->customer->name, 'creator' => $o->creator?->name,
                    'total' => $o->total, 'created_at' => $o->created_at->toIso8601String(),
                    'kilos' => number_format((float) $o->items->sum(fn ($i) => (float) $i->quantity * (float) ($i->product->weight_kg ?? 0)), 3, '.', ''),
                    'summary' => $o->items->map(fn ($i) => rtrim(rtrim((string) $i->quantity, '0'), '.').' × '.$i->product->name)->implode(' · '),
                ])->values()
            : null;

        return Inertia::render('Cash/Index', [
            'pending_orders' => $pendingOrders,
            'current' => $current ? [
                'id' => $current->id,
                'opened_at' => $current->opened_at->toIso8601String(),
                'summary' => $this->cash->summary($current),
                'movements' => $current->movements()->latest('id')->get()->map(fn (CashMovement $m) => [
                    'id' => $m->id, 'type' => $m->type, 'concept' => $m->concept, 'amount' => $m->amount,
                    'status' => $m->status, 'time' => $m->created_at->toIso8601String(),
                ]),
            ] : null,
            'history' => $history,
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate(['opening_amount' => ['required', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2']], [], ['opening_amount' => 'monto de apertura']);

        try {
            $this->cash->open((string) $data['opening_amount'], $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['opening_amount' => $e->getMessage()]);
        }

        return back()->with('success', 'Caja abierta.');
    }

    public function movement(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in([CashMovement::INCOME, CashMovement::EXPENSE])],
            'concept' => ['required', 'string', 'min:3', 'max:200'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
        ], [], ['type' => 'tipo', 'concept' => 'concepto', 'amount' => 'monto']);

        $session = $this->cash->current();
        if (! $session) {
            throw ValidationException::withMessages(['amount' => 'No hay una caja abierta.']);
        }

        try {
            $this->cash->addMovement($session, $data, $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return back()->with('success', 'Movimiento registrado.');
    }

    public function annulMovement(Request $request, CashMovement $movement): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], [], ['reason' => 'motivo']);

        try {
            $this->cash->annulMovement($movement, $data['reason'], $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        return back()->with('success', 'Movimiento anulado.');
    }

    public function close(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'counted_amount' => ['required', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:300'],
        ], [], ['counted_amount' => 'efectivo contado', 'notes' => 'observaciones']);

        $session = $this->cash->current();
        if (! $session) {
            throw ValidationException::withMessages(['counted_amount' => 'No hay una caja abierta.']);
        }

        try {
            $this->cash->close($session, (string) $data['counted_amount'], $data['notes'] ?? null, $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['counted_amount' => $e->getMessage()]);
        }

        return back()->with('success', 'Caja cerrada.');
    }
}
