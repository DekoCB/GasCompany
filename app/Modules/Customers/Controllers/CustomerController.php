<?php

declare(strict_types=1);

namespace App\Modules\Customers\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Containers\Models\ContainerMovement;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Requests\SaveCustomerRequest;
use App\Shared\Enums\DocumentType;
use App\Shared\Services\AuditLogger;
use App\Shared\Support\DataTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $type = (string) $request->query('document_type', '');

        $query = Customer::query()
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when(in_array($type, DocumentType::values(), true), fn ($q) => $q->where('document_type', $type));

        $customers = DataTable::paginate(
            $request,
            $query,
            searchable: ['name', 'trade_name', 'document_number', 'email', 'phone'],
            sortable: ['name', 'document_number', 'credit_limit', 'is_active', 'created_at'],
            defaultSort: ['sort' => 'name', 'direction' => 'asc'],
        )->through(fn (Customer $c) => [
            'id' => $c->id,
            'document_type' => $c->document_type,
            'document_number' => $c->document_number,
            'name' => $c->name,
            'trade_name' => $c->trade_name,
            'phone' => $c->phone,
            'email' => $c->email,
            'credit_limit' => $c->credit_limit,
            'is_active' => $c->is_active,
        ]);

        return Inertia::render('Customers/Index', [
            'customers' => $customers,
            'filters' => [
                ...DataTable::state($request, 'name', 'asc'),
                'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
                'document_type' => in_array($type, DocumentType::values(), true) ? $type : '',
            ],
            'documentTypes' => DocumentType::options(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Customers/Form', ['customer' => null, 'documentTypes' => DocumentType::options()]);
    }

    public function store(SaveCustomerRequest $request): RedirectResponse
    {
        $customer = new Customer($this->attributes($request));
        $customer->save();

        $this->audit->log('customer.created', "Cliente {$customer->name} creado", $customer, [
            'document' => $customer->document_type.' '.$customer->document_number,
        ]);

        return redirect()->route('customers.index')->with('success', "Cliente {$customer->name} creado.");
    }

    /** Ficha del cliente: cada bloque solo se envía si el usuario puede ver ese módulo. */
    public function show(Request $request, Customer $customer): Response
    {
        $user = $request->user();
        $today = now()->toDateString();
        $props = [
            'customer' => $customer->only(['id', 'document_type', 'document_number', 'name', 'trade_name', 'address', 'phone', 'email', 'contact_name', 'credit_limit', 'price_tier', 'notes', 'is_active']),
        ];

        if ($user->can('sales.view')) {
            $sales = DB::table('sales')->where('customer_id', $customer->id)->where('status', 'completed');
            $props['totals'] = ['count' => (clone $sales)->count(), 'amount' => (string) (clone $sales)->sum('total'), 'last' => (clone $sales)->max('sale_date')];
            $props['sales'] = DB::table('sales')->where('customer_id', $customer->id)->orderByDesc('id')->limit(15)
                ->get(['id', 'number', 'sale_date', 'payment_type', 'status', 'total']);
            $props['topProducts'] = DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')->join('products as p', 'p.id', '=', 'i.product_id')
                ->where('s.customer_id', $customer->id)->where('s.status', 'completed')->groupBy('p.id', 'p.name')
                ->selectRaw('p.name, sum(i.line_total) as amount')->orderByDesc('amount')->limit(5)->get()
                ->map(fn ($r) => ['label' => $r->name, 'value' => (float) $r->amount]);
        }

        if ($user->can('credits.view')) {
            $row = DB::table('installments as i')->join('sales as s', 's.id', '=', 'i.sale_id')->where('s.customer_id', $customer->id)->where('s.status', 'completed')
                ->selectRaw('coalesce(sum(i.amount - i.paid_amount), 0) as pending, coalesce(sum(case when i.due_date < ? then i.amount - i.paid_amount else 0 end), 0) as overdue', [$today])->first();
            $props['debt'] = ['pending' => (string) $row->pending, 'overdue' => (string) $row->overdue, 'available' => (string) max(0, (float) $customer->credit_limit - (float) $row->pending)];
        }

        if ($user->can('collections.view')) {
            $props['collections'] = DB::table('collections')->where('customer_id', $customer->id)->orderByDesc('id')->limit(10)
                ->get(['id', 'number', 'collection_date', 'amount', 'status']);
        }

        if ($user->can('containers.view')) {
            $signed = ContainerMovement::SIGNED_SUM;
            $props['containers'] = DB::table('container_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')->where('m.customer_id', $customer->id)
                ->groupBy('p.id', 'p.name')->havingRaw("{$signed} > 0")->selectRaw("p.name, {$signed} as balance")->get();
        }

        return Inertia::render('Customers/Show', $props);
    }

    public function edit(Customer $customer): Response
    {
        return Inertia::render('Customers/Form', [
            'customer' => $customer->only([
                'id', 'document_type', 'document_number', 'name', 'trade_name', 'address',
                'phone', 'email', 'contact_name', 'credit_limit', 'price_tier', 'price_per_kg', 'notes', 'is_active',
            ]),
            'documentTypes' => DocumentType::options(),
        ]);
    }

    public function update(SaveCustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->fill($this->attributes($request));
        $changed = array_keys($customer->getDirty());
        $customer->save();

        $this->audit->log('customer.updated', "Cliente {$customer->name} actualizado", $customer, ['fields' => $changed]);

        return redirect()->route('customers.index')->with('success', "Cliente {$customer->name} actualizado.");
    }

    public function toggleActive(Customer $customer): RedirectResponse
    {
        $customer->forceFill(['is_active' => ! $customer->is_active])->save();

        $this->audit->log(
            $customer->is_active ? 'customer.activated' : 'customer.deactivated',
            'Cliente '.$customer->name.($customer->is_active ? ' activado' : ' desactivado'),
            $customer,
        );

        return back()->with('success', $customer->is_active ? 'Cliente activado.' : 'Cliente desactivado.');
    }

    /** @return array<string, mixed> */
    private function attributes(SaveCustomerRequest $request): array
    {
        $data = $request->validated();
        $data['credit_limit'] = $data['credit_limit'] ?? 0;
        $data['price_tier'] = $data['price_tier'] ?? 'retail';

        return $data;
    }
}
