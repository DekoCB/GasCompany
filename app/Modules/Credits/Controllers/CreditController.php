<?php

declare(strict_types=1);

namespace App\Modules\Credits\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\Sale;
use App\Shared\Support\DataTable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cartera de créditos: ventas a crédito vigentes con su saldo y vencimientos.
 */
class CreditController extends Controller
{
    public function index(Request $request): Response
    {
        $state = (string) $request->query('state', '');
        $today = now()->toDateString();

        $pending = '(select coalesce(sum(i.amount - i.paid_amount), 0) from installments i where i.sale_id = sales.id)';
        $overdue = '(select coalesce(sum(i.amount - i.paid_amount), 0) from installments i where i.sale_id = sales.id and i.due_date < ? and i.paid_amount < i.amount)';
        $nextDue = '(select min(i.due_date) from installments i where i.sale_id = sales.id and i.paid_amount < i.amount)';

        $query = Sale::query()
            ->join('customers', 'customers.id', '=', 'sales.customer_id')
            ->where('sales.payment_type', Sale::CREDIT)
            ->where('sales.status', Sale::COMPLETED)
            ->selectRaw("sales.id, sales.number, sales.sale_date, sales.total, customers.name as customer_name, {$pending} as pending, {$overdue} as overdue, {$nextDue} as next_due", [$today])
            ->when($state === 'pending', fn ($q) => $q->whereRaw("{$pending} > 0"))
            ->when($state === 'overdue', fn ($q) => $q->whereRaw("{$overdue} > 0", [$today]))
            ->when($state === 'paid', fn ($q) => $q->whereRaw("{$pending} = 0"));

        $credits = DataTable::paginate(
            $request,
            $query,
            searchable: ['sales.number', 'customers.name', 'customers.document_number'],
            sortable: ['sales.id', 'sales.sale_date', 'sales.total', 'customers.name', 'pending', 'next_due'],
            defaultSort: ['sort' => 'sales.id', 'direction' => 'desc'],
        )->through(fn ($s) => [
            'id' => $s->id,
            'number' => $s->number,
            'date' => $s->sale_date->toDateString(),
            'customer' => $s->customer_name,
            'total' => $s->total,
            'pending' => bcadd((string) $s->pending, '0', 2),
            'overdue' => bcadd((string) $s->overdue, '0', 2),
            'next_due' => $s->next_due,
        ]);

        // Totales de la cartera completa (no solo de la página).
        $totals = Sale::query()
            ->where('sales.payment_type', Sale::CREDIT)->where('sales.status', Sale::COMPLETED)
            ->selectRaw("coalesce(sum({$pending}), 0) as pending, coalesce(sum({$overdue}), 0) as overdue", [$today])
            ->first();

        return Inertia::render('Credits/Index', [
            'credits' => $credits,
            'filters' => [...DataTable::state($request, 'sales.id', 'desc'), 'state' => in_array($state, ['pending', 'overdue', 'paid'], true) ? $state : ''],
            'totals' => ['pending' => bcadd((string) $totals->pending, '0', 2), 'overdue' => bcadd((string) $totals->overdue, '0', 2)],
        ]);
    }
}
