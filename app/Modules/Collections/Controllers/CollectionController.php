<?php

declare(strict_types=1);

namespace App\Modules\Collections\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Collections\Models\Collection;
use App\Modules\Collections\Requests\SaveCollectionRequest;
use App\Modules\Collections\Services\CollectionService;
use App\Modules\Sales\Models\Sale;
use App\Shared\Support\DataTable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CollectionController extends Controller
{
    public function __construct(private readonly CollectionService $collections) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');

        $query = Collection::query()
            ->join('customers', 'customers.id', '=', 'collections.customer_id')
            ->join('sales', 'sales.id', '=', 'collections.sale_id')
            ->select([
                'collections.id', 'collections.number', 'collections.collection_date', 'collections.amount', 'collections.method',
                'collections.reference', 'collections.status', 'collections.cash_amount', 'collections.bank_amount', 'collections.fise_amount', 'collections.bank', 'customers.name as customer_name', 'sales.number as sale_number',
            ])
            ->when(in_array($status, [Collection::ACTIVE, Collection::ANNULLED], true), fn ($q) => $q->where('collections.status', $status));

        $list = DataTable::paginate(
            $request,
            $query,
            searchable: ['collections.number', 'sales.number', 'customers.name', 'collections.reference'],
            sortable: ['collections.id', 'collections.collection_date', 'collections.amount', 'customers.name', 'collections.status'],
            defaultSort: ['sort' => 'collections.id', 'direction' => 'desc'],
        )->through(fn ($c) => [
            'id' => $c->id,
            'number' => $c->number,
            'date' => $c->collection_date->toDateString(),
            'customer' => $c->customer_name,
            'sale' => $c->sale_number,
            'amount' => $c->amount,
            'method' => Collection::METHODS[$c->method] ?? $c->method,
            'reference' => $c->reference,
            'split' => collect([
                $c->cash_amount > 0 ? 'Efectivo '.number_format((float) $c->cash_amount, 2) : null,
                $c->bank_amount > 0 ? ($c->bank ?: 'Banco').' '.number_format((float) $c->bank_amount, 2) : null,
                $c->fise_amount > 0 ? 'FISE '.number_format((float) $c->fise_amount, 2) : null,
            ])->filter()->implode(' · '),
            'status' => $c->status,
        ]);

        return Inertia::render('Collections/Index', [
            'collections' => $list,
            'filters' => [...DataTable::state($request, 'collections.id', 'desc'), 'status' => in_array($status, [Collection::ACTIVE, Collection::ANNULLED], true) ? $status : ''],
        ]);
    }

    public function create(Request $request): Response
    {
        $pending = '(select coalesce(sum(i.amount - i.paid_amount), 0) from installments i where i.sale_id = sales.id)';

        $sales = Sale::query()
            ->join('customers', 'customers.id', '=', 'sales.customer_id')
            ->where('sales.payment_type', Sale::CREDIT)->where('sales.status', Sale::COMPLETED)
            ->whereRaw("{$pending} > 0")
            ->selectRaw("sales.id, sales.number, customers.name as customer_name, {$pending} as pending")
            ->orderBy('customers.name')->orderBy('sales.id')
            ->limit(1000)->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'label' => "{$s->number} · {$s->customer_name}",
                'pending' => bcadd((string) $s->pending, '0', 2),
            ]);

        return Inertia::render('Collections/Form', [
            'sales' => $sales,
            'methods' => collect(Collection::METHODS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'selectedSale' => $request->integer('sale') ?: null,
        ]);
    }

    public function store(SaveCollectionRequest $request): RedirectResponse
    {
        $sale = Sale::query()->findOrFail($request->validated('sale_id'));

        try {
            $collection = $this->collections->register($sale, $request->validated(), $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }

        return redirect()->route('collections.index')->with('success', "Cobranza {$collection->number} registrada.");
    }

    public function annul(Request $request, Collection $collection): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], [], ['reason' => 'motivo']);

        try {
            $this->collections->annul($collection, $data['reason'], $request->user());
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['reason' => $e->getMessage()]);
        }

        return back()->with('success', "Cobranza {$collection->number} anulada.");
    }
}
