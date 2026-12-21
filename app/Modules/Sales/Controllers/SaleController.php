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
            ->when(in_array($status, [Sale::COMPLETED, Sale::ANNULLED], true), fn ($q) => $q->where('sales.status', $status))
            ->when(in_array($type, [Sale::CASH, Sale::CREDIT], true), fn ($q) => $q->where('sales.payment_type', $type));

        $list = DataTable::paginate(
            $request,
            $query,
            searchable: ['sales.number', 'customers.name', 'customers.document_number'],
            sortable: ['sales.id', 'sales.sale_date', 'sales.total', 'customers.name', 'sales.status'],
            defaultSort: ['sort' => 'sales.id', 'direction' => 'desc'],
        )->through(fn ($s) => [
            'id' => $s->id,
            'number' => $s->number,
            'date' => $s->sale_date->toDateString(),
            'customer' => $s->customer_name,
            'payment_type' => $s->payment_type,
            'status' => $s->status,
            'total' => $s->total,
        ]);

        return Inertia::render('Sales/Index', [
            'sales' => $list,
            'filters' => [
                ...DataTable::state($request, 'sales.id', 'desc'),
                'status' => in_array($status, [Sale::COMPLETED, Sale::ANNULLED], true) ? $status : '',
                'payment_type' => in_array($type, [Sale::CASH, Sale::CREDIT], true) ? $type : '',
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $allowExceed = (bool) SystemParameter::value('credit.allow_exceed_limit_with_approval', true);

        return Inertia::render('Sales/Form', [
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->limit(1000)
                ->get(['id', 'name', 'document_number', 'credit_limit', 'price_tier'])
                ->map(fn (Customer $c) => [
                    'id' => $c->id,
                    'label' => "{$c->name} · {$c->document_number}",
                    'credit_limit' => $c->credit_limit,
                    'price_tier' => $c->price_tier,
                    'outstanding' => SaleService::outstandingBalance($c->id),
                ]),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()->where('is_active', true)->with('unit:id,code')->orderBy('name')->limit(1000)
                ->get(['id', 'sku', 'name', 'unit_id', 'sale_price', 'wholesale_price', 'is_inventoried'])
                ->map(fn (Product $p) => [
                    'id' => $p->id,
                    'label' => "{$p->sku} · {$p->name}",
                    'unit' => $p->unit->code,
                    'price' => $p->sale_price,
                    'wholesale_price' => $p->wholesale_price,
                    'is_inventoried' => $p->is_inventoried,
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

        return Inertia::render('Sales/Show', [
            'sale' => [
                'id' => $sale->id,
                'number' => $sale->number,
                'status' => $sale->status,
                'payment_type' => $sale->payment_type,
                'date' => $sale->sale_date->toDateString(),
                'customer' => $sale->customer->name,
                'customer_document' => $sale->customer->document_type.' '.$sale->customer->document_number,
                'warehouse' => $sale->warehouse->name,
                'notes' => $sale->notes,
                'total' => $sale->total,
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
