<?php

declare(strict_types=1);

namespace App\Modules\Orders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InsufficientStockException;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Requests\SaveOrderRequest;
use App\Modules\Orders\Services\OrderService;
use App\Modules\Products\Models\Product;
use App\Shared\Support\DataTable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orders) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');

        $query = Order::query()
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->leftJoin('users', 'users.id', '=', 'orders.created_by')
            ->select(['orders.id', 'orders.number', 'orders.status', 'orders.total', 'orders.created_at', 'customers.name as customer_name', 'users.name as creator_name'])
            ->when(in_array($status, [Order::PENDING, Order::CHARGED, Order::CANCELLED], true), fn ($q) => $q->where('orders.status', $status));

        $list = DataTable::paginate(
            $request,
            $query,
            searchable: ['orders.number', 'customers.name'],
            sortable: ['orders.id', 'orders.total', 'customers.name', 'orders.status'],
            defaultSort: ['sort' => 'orders.id', 'direction' => 'desc'],
        )->through(fn ($o) => [
            'id' => $o->id,
            'number' => $o->number,
            'customer' => $o->customer_name,
            'creator' => $o->creator_name,
            'status' => $o->status,
            'total' => $o->total,
            'created_at' => $o->created_at->toIso8601String(),
        ]);

        return Inertia::render('Orders/Index', [
            'orders' => $list,
            'filters' => [
                ...DataTable::state($request, 'orders.id', 'desc'),
                'status' => in_array($status, [Order::PENDING, Order::CHARGED, Order::CANCELLED], true) ? $status : '',
            ],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Orders/Form', [
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->limit(1000)
                ->get(['id', 'name', 'document_number'])
                ->map(fn (Customer $c) => ['id' => $c->id, 'label' => "{$c->name} · {$c->document_number}"]),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->where('is_active', true)->with('unit:id,code')->orderBy('name')->limit(1000)
                ->get(['id', 'sku', 'name', 'unit_id', 'weight_kg'])
                ->map(fn (Product $p) => ['id' => $p->id, 'label' => "{$p->sku} · {$p->name}", 'unit' => $p->unit->code, 'weight_kg' => $p->weight_kg]),
        ]);
    }

    public function store(SaveOrderRequest $request): RedirectResponse
    {
        try {
            $order = $this->orders->create($request->validated(), $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['order' => $e->getMessage()]);
        }

        return redirect()->route('orders.show', $order)->with('success', "Pedido {$order->number} enviado a caja.");
    }

    public function show(Order $order): Response
    {
        $order->load(['customer:id,name,document_type,document_number', 'warehouse:id,name', 'creator:id,name', 'sale:id,number', 'items.product:id,sku,name,unit_id,weight_kg', 'items.product.unit:id,code']);

        return Inertia::render('Orders/Show', [
            'order' => [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status,
                'customer' => $order->customer->name,
                'customer_document' => strtoupper($order->customer->document_type).' '.$order->customer->document_number,
                'warehouse' => $order->warehouse->name,
                'created_by' => $order->creator?->name,
                'created_at' => $order->created_at->toIso8601String(),
                'notes' => $order->notes,
                'total' => $order->total,
                'sale' => $order->sale ? ['id' => $order->sale->id, 'number' => $order->sale->number] : null,
                'cancel_reason' => $order->cancel_reason,
                'kilos' => number_format((float) $order->items->sum(fn ($i) => (float) $i->quantity * (float) ($i->product->weight_kg ?? 0)), 3, '.', ''),
                'items' => $order->items->map(fn ($i) => [
                    'id' => $i->id, 'sku' => $i->product->sku, 'name' => $i->product->name, 'unit' => $i->product->unit->code,
                    'quantity' => $i->quantity, 'unit_price' => $i->unit_price, 'line_total' => $i->line_total,
                ]),
            ],
        ]);
    }

    public function charge(Request $request, Order $order): RedirectResponse
    {
        try {
            $sale = $this->orders->charge($order, $request->user());
        } catch (InsufficientStockException|DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('sales.show', $sale)->with('success', "Pedido {$order->number} cobrado. Venta {$sale->number} registrada.");
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], [], ['reason' => 'motivo']);

        try {
            $this->orders->cancel($order, $data['reason'], $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        return back()->with('success', "Pedido {$order->number} anulado.");
    }
}
