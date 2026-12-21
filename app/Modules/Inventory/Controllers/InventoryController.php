<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Enums\MovementReason;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Requests\StockAdjustmentRequest;
use App\Modules\Inventory\Requests\StockTransferRequest;
use App\Modules\Inventory\Services\InsufficientStockException;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Products\Models\Product;
use App\Shared\Services\AuditLogger;
use App\Shared\Support\DataTable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    private const ADJUSTMENT_REASONS = ['adjustment_in', 'adjustment_out'];

    public function __construct(private readonly StockService $stock, private readonly AuditLogger $audit) {}

    public function stock(Request $request): Response
    {
        $warehouse = (int) $request->query('warehouse', 0);
        $low = $request->boolean('low');

        $query = StockLevel::query()
            ->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'stock_levels.warehouse_id')
            ->select([
                'stock_levels.id', 'stock_levels.quantity',
                'products.sku', 'products.name as product_name', 'products.min_stock',
                'warehouses.name as warehouse_name',
            ])
            ->when($warehouse > 0, fn ($q) => $q->where('stock_levels.warehouse_id', $warehouse))
            ->when($low, fn ($q) => $q->where('products.min_stock', '>', 0)->whereColumn('stock_levels.quantity', '<=', 'products.min_stock'));

        $levels = DataTable::paginate(
            $request,
            $query,
            searchable: ['products.sku', 'products.name'],
            sortable: ['products.name', 'products.sku', 'warehouses.name', 'stock_levels.quantity'],
            defaultSort: ['sort' => 'products.name', 'direction' => 'asc'],
        )->through(fn ($l) => [
            'id' => $l->id,
            'sku' => $l->sku,
            'product' => $l->product_name,
            'warehouse' => $l->warehouse_name,
            'quantity' => $l->quantity,
            'min_stock' => $l->min_stock,
            'is_low' => bccomp((string) $l->min_stock, '0', 3) > 0 && bccomp((string) $l->quantity, (string) $l->min_stock, 3) <= 0,
        ]);

        return Inertia::render('Inventory/Stock', [
            'levels' => $levels,
            'filters' => [
                ...DataTable::state($request, 'products.name', 'asc'),
                'warehouse' => $warehouse > 0 ? (string) $warehouse : '',
                'low' => $low ? '1' : '',
            ],
            'warehouses' => Warehouse::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function kardex(Request $request): Response
    {
        $product = (int) $request->query('product', 0);
        $warehouse = (int) $request->query('warehouse', 0);

        $query = StockMovement::query()
            ->with(['product:id,sku,name', 'warehouse:id,name', 'user:id,name'])
            ->when($product > 0, fn ($q) => $q->where('product_id', $product))
            ->when($warehouse > 0, fn ($q) => $q->where('warehouse_id', $warehouse));

        $movements = DataTable::paginate(
            $request,
            $query,
            sortable: ['id', 'created_at'],
            defaultSort: ['sort' => 'id', 'direction' => 'desc'],
        )->through(fn (StockMovement $m) => [
            'id' => $m->id,
            'created_at' => $m->created_at?->toIso8601String(),
            'product' => $m->product->sku.' · '.$m->product->name,
            'warehouse' => $m->warehouse->name,
            'direction' => $m->direction,
            'reason' => $m->reason->value,
            'reason_label' => $m->reason->label(),
            'quantity' => $m->quantity,
            'balance_after' => $m->balance_after,
            'unit_cost' => $m->unit_cost,
            'notes' => $m->notes,
            'user' => $m->user?->name,
            'is_reversal' => $m->reverses_id !== null,
            'can_reverse' => in_array($m->reason->value, self::ADJUSTMENT_REASONS, true) && $m->reverses_id === null,
        ]);

        return Inertia::render('Inventory/Kardex', [
            'movements' => $movements,
            'filters' => [
                ...DataTable::state($request, 'id', 'desc'),
                'product' => $product > 0 ? (string) $product : '',
                'warehouse' => $warehouse > 0 ? (string) $warehouse : '',
            ],
            'products' => $this->inventoriedProducts(false),
            'warehouses' => Warehouse::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function createAdjustment(): Response
    {
        return Inertia::render('Inventory/AdjustmentForm', $this->formOptions());
    }

    public function storeAdjustment(StockAdjustmentRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $reason = $data['direction'] === 'in' ? MovementReason::AdjustmentIn : MovementReason::AdjustmentOut;

        try {
            $movement = $this->stock->move(
                (int) $data['warehouse_id'], (int) $data['product_id'], $data['direction'], $reason,
                (string) $data['quantity'], isset($data['unit_cost']) ? (string) $data['unit_cost'] : null,
                notes: $data['notes'], user: $request->user(),
            );
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['product_id' => $e->getMessage()]);
        }

        $this->audit->log('inventory.adjusted', "Ajuste de inventario #{$movement->id}", $movement, [
            'direction' => $data['direction'], 'quantity' => (string) $data['quantity'], 'reason' => $data['notes'],
        ]);

        return redirect()->route('inventory.kardex', ['product' => $data['product_id']])->with('success', 'Ajuste registrado.');
    }

    public function createTransfer(): Response
    {
        return Inertia::render('Inventory/TransferForm', $this->formOptions());
    }

    public function storeTransfer(StockTransferRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $result = $this->stock->transfer(
                (int) $data['from_warehouse_id'], (int) $data['to_warehouse_id'], (int) $data['product_id'],
                (string) $data['quantity'], $data['notes'] ?? null, $request->user(),
            );
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['product_id' => $e->getMessage()]);
        }

        $this->audit->log('inventory.transferred', "Transferencia de inventario #{$result['out']->id}", $result['out'], [
            'from' => $data['from_warehouse_id'], 'to' => $data['to_warehouse_id'], 'quantity' => (string) $data['quantity'],
        ]);

        return redirect()->route('inventory.kardex', ['product' => $data['product_id']])->with('success', 'Transferencia registrada.');
    }

    /**
     * Revierte un ajuste con un movimiento compensatorio (el original no se toca).
     */
    public function reverse(Request $request, StockMovement $movement): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);

        if (! in_array($movement->reason->value, self::ADJUSTMENT_REASONS, true)) {
            throw ValidationException::withMessages(['reason' => 'Solo se pueden revertir ajustes manuales desde aquí.']);
        }

        try {
            $reversal = DB::transaction(fn () => $this->stock->reverse($movement, MovementReason::Reversal, $data['reason'], $request->user()));
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        $this->audit->log('inventory.reversed', "Reversión del movimiento #{$movement->id}", $reversal, ['reason' => $data['reason']]);

        return back()->with('success', 'Movimiento revertido.');
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        return [
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => $this->inventoriedProducts(true),
        ];
    }

    /** @return Collection<int, array{id: int, label: string}> */
    private function inventoriedProducts(bool $onlyActive): Collection
    {
        return Product::query()
            ->where('is_inventoried', true)
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')
            ->limit(1000)
            ->get(['id', 'sku', 'name'])
            ->map(fn (Product $p) => ['id' => $p->id, 'label' => "{$p->sku} · {$p->name}"]);
    }
}
