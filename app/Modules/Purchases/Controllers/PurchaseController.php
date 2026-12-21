<?php

declare(strict_types=1);

namespace App\Modules\Purchases\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InsufficientStockException;
use App\Modules\Products\Models\Product;
use App\Modules\Purchases\Models\Purchase;
use App\Modules\Purchases\Requests\SavePurchaseRequest;
use App\Modules\Purchases\Services\PurchaseService;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Support\DataTable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseController extends Controller
{
    public function __construct(private readonly PurchaseService $purchases) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $valid = [Purchase::DRAFT, Purchase::RECEIVED, Purchase::ANNULLED];

        $query = Purchase::query()
            ->join('suppliers', 'suppliers.id', '=', 'purchases.supplier_id')
            ->select(['purchases.id', 'purchases.number', 'purchases.purchase_date', 'purchases.status', 'purchases.total', 'purchases.supplier_document', 'suppliers.name as supplier_name'])
            ->when(in_array($status, $valid, true), fn ($q) => $q->where('purchases.status', $status));

        $list = DataTable::paginate(
            $request,
            $query,
            searchable: ['purchases.number', 'purchases.supplier_document', 'suppliers.name'],
            sortable: ['purchases.id', 'purchases.purchase_date', 'purchases.total', 'suppliers.name', 'purchases.status'],
            defaultSort: ['sort' => 'purchases.id', 'direction' => 'desc'],
        )->through(fn ($p) => [
            'id' => $p->id,
            'number' => $p->number,
            'date' => $p->purchase_date->toDateString(),
            'supplier' => $p->supplier_name,
            'supplier_document' => $p->supplier_document,
            'status' => $p->status,
            'total' => $p->total,
        ]);

        return Inertia::render('Purchases/Index', [
            'purchases' => $list,
            'filters' => [
                ...DataTable::state($request, 'purchases.id', 'desc'),
                'status' => in_array($status, $valid, true) ? $status : '',
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Purchases/Form', ['purchase' => null, ...$this->options()]);
    }

    public function store(SavePurchaseRequest $request): RedirectResponse
    {
        $purchase = $this->purchases->create($request->validated(), $request->user());

        return redirect()->route('purchases.show', $purchase)->with('success', "Compra {$purchase->number} creada como borrador.");
    }

    public function show(Purchase $purchase): Response
    {
        $purchase->load(['supplier:id,name,document_type,document_number', 'warehouse:id,name', 'creator:id,name', 'items.product:id,sku,name,unit_id', 'items.product.unit:id,code']);

        return Inertia::render('Purchases/Show', [
            'purchase' => [
                'id' => $purchase->id,
                'number' => $purchase->number,
                'status' => $purchase->status,
                'date' => $purchase->purchase_date->toDateString(),
                'supplier' => $purchase->supplier->name,
                'supplier_document_id' => $purchase->supplier->document_type.' '.$purchase->supplier->document_number,
                'supplier_document' => $purchase->supplier_document,
                'payment_type' => $purchase->payment_type,
                'due_date' => $purchase->due_date?->toDateString(),
                'paid_amount' => $purchase->paid_amount,
                'warehouse' => $purchase->warehouse->name,
                'notes' => $purchase->notes,
                'total' => $purchase->total,
                'created_by' => $purchase->creator?->name,
                'received_at' => $purchase->received_at?->toIso8601String(),
                'annulled_at' => $purchase->annulled_at?->toIso8601String(),
                'annul_reason' => $purchase->annul_reason,
                'items' => $purchase->items->map(fn ($i) => [
                    'id' => $i->id,
                    'sku' => $i->product->sku,
                    'name' => $i->product->name,
                    'unit' => $i->product->unit->code,
                    'quantity' => $i->quantity,
                    'unit_cost' => $i->unit_cost,
                    'line_total' => $i->line_total,
                ]),
            ],
        ]);
    }

    public function edit(Purchase $purchase): Response|RedirectResponse
    {
        if ($purchase->status !== Purchase::DRAFT) {
            return redirect()->route('purchases.show', $purchase)->with('error', 'Solo se pueden editar compras en borrador.');
        }

        $purchase->load('items');

        return Inertia::render('Purchases/Form', [
            'purchase' => [
                'id' => $purchase->id,
                'number' => $purchase->number,
                'supplier_id' => $purchase->supplier_id,
                'warehouse_id' => $purchase->warehouse_id,
                'purchase_date' => $purchase->purchase_date->toDateString(),
                'supplier_document' => $purchase->supplier_document,
                'payment_type' => $purchase->payment_type,
                'due_date' => $purchase->due_date?->toDateString(),
                'notes' => $purchase->notes,
                'items' => $purchase->items->map(fn ($i) => [
                    'product_id' => $i->product_id,
                    'quantity' => $i->quantity,
                    'unit_cost' => $i->unit_cost,
                ]),
            ],
            ...$this->options(),
        ]);
    }

    public function update(SavePurchaseRequest $request, Purchase $purchase): RedirectResponse
    {
        try {
            $this->purchases->update($purchase, $request->validated(), $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['purchase' => $e->getMessage()]);
        }

        return redirect()->route('purchases.show', $purchase)->with('success', 'Compra actualizada.');
    }

    public function receive(Request $request, Purchase $purchase): RedirectResponse
    {
        try {
            $this->purchases->receive($purchase, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Compra {$purchase->number} recibida: el stock fue actualizado.");
    }

    public function annul(Request $request, Purchase $purchase): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], [], ['reason' => 'motivo']);

        try {
            $this->purchases->annul($purchase, $data['reason'], $request->user());
        } catch (InsufficientStockException $e) {
            throw ValidationException::withMessages(['reason' => 'No se puede anular: '.$e->getMessage()]);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        return back()->with('success', "Compra {$purchase->number} anulada.");
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->where('is_active', true)->where('is_inventoried', true)->with('unit:id,code')->orderBy('name')->limit(1000)
                ->get(['id', 'sku', 'name', 'unit_id'])
                ->map(fn (Product $p) => ['id' => $p->id, 'label' => "{$p->sku} · {$p->name}", 'unit' => $p->unit->code]),
        ];
    }
}
