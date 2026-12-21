<?php

declare(strict_types=1);

namespace App\Modules\AccountStatements\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Collections\Models\Collection;
use App\Modules\Customers\Models\Customer;
use App\Modules\Sales\Models\Installment;
use App\Modules\Sales\Models\Sale;
use App\Shared\Exports\TabularDocument;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Estado de cuenta por cliente: cargos (ventas a crédito), abonos (cobranzas),
 * saldo acumulado y cuotas con su situación. Excluye documentos anulados.
 */
class StatementController extends Controller
{
    public function index(Request $request): Response
    {
        $customerId = $request->integer('customer');
        $customer = $customerId > 0 ? Customer::query()->find($customerId) : null;

        return Inertia::render('AccountStatements/Index', [
            'customers' => Customer::query()
                ->whereIn('id', Sale::query()->where('payment_type', Sale::CREDIT)->select('customer_id'))
                ->orderBy('name')->get(['id', 'name', 'document_number'])
                ->map(fn (Customer $c) => ['id' => $c->id, 'label' => "{$c->name} · {$c->document_number}"]),
            'selected' => $customer?->id,
            'statement' => $customer ? $this->build($customer) : null,
        ]);
    }

    /** Exporta el estado de cuenta (movimientos con saldo acumulado) en CSV, Excel o PDF. */
    public function export(Request $request, AuditLogger $audit): HttpResponse
    {
        $data = $request->validate([
            'customer' => ['required', 'integer', Rule::exists('customers', 'id')],
            'format' => ['nullable', Rule::in(TabularDocument::FORMATS)],
        ], [], ['customer' => 'cliente', 'format' => 'formato']);

        $customer = Customer::query()->findOrFail($data['customer']);
        $statement = $this->build($customer);
        $format = $data['format'] ?? 'pdf';

        $audit->log('statement.exported', "Estado de cuenta exportado: {$customer->name}", $customer, ['format' => $format], $request->user());

        $rows = $statement['entries']->map(fn (array $e) => [
            'date' => $e['date'], 'document' => $e['document'], 'detail' => $e['detail'],
            'charge' => bcadd((string) $e['charge'], '0', 2), 'payment' => bcadd((string) $e['payment'], '0', 2), 'balance' => $e['balance'],
        ])->all();

        return TabularDocument::download(
            $format, 'Estado de cuenta', 'estado-de-cuenta-'.$customer->id.'-'.now()->format('Ymd'),
            ['date' => 'Fecha', 'document' => 'Documento', 'detail' => 'Detalle', 'charge' => 'Cargo', 'payment' => 'Abono', 'balance' => 'Saldo'],
            $rows, ['charge' => $statement['summary']['charged'], 'payment' => $statement['summary']['paid'], 'balance' => $statement['summary']['balance']],
            ['charge', 'payment', 'balance'],
            [['Cliente', $statement['customer']['name'].' · '.$statement['customer']['document']], ['Saldo vencido', 'S/ '.number_format((float) $statement['summary']['overdue'], 2)], ['Al', $statement['generated_on']]],
        );
    }

    /** @return array<string, mixed> */
    private function build(Customer $customer): array
    {
        $today = now()->toDateString();

        $sales = Sale::query()->where('customer_id', $customer->id)->where('payment_type', Sale::CREDIT)->where('status', Sale::COMPLETED)->get();
        $collections = Collection::query()->where('customer_id', $customer->id)->where('status', Collection::ACTIVE)->with('sale:id,number')->get();

        $entries = collect()
            ->concat($sales->map(fn (Sale $s) => [
                'sort' => $s->sale_date->toDateString().'-0-'.str_pad((string) $s->id, 10, '0', STR_PAD_LEFT),
                'date' => $s->sale_date->toDateString(), 'type' => 'sale', 'document' => $s->number,
                'detail' => 'Venta a crédito', 'charge' => $s->total, 'payment' => '0.00',
            ]))
            ->concat($collections->map(fn (Collection $c) => [
                'sort' => $c->collection_date->toDateString().'-1-'.str_pad((string) $c->id, 10, '0', STR_PAD_LEFT),
                'date' => $c->collection_date->toDateString(), 'type' => 'collection', 'document' => $c->number,
                'detail' => 'Cobranza de '.$c->sale->number, 'charge' => '0.00', 'payment' => $c->amount,
            ]))
            ->sortBy('sort')->values();

        $balance = '0';
        $rows = $entries->map(function (array $e) use (&$balance) {
            $balance = bcadd(bcsub($balance, (string) $e['payment'], 2), (string) $e['charge'], 2);

            return [...collect($e)->except('sort')->all(), 'balance' => $balance];
        });

        $installments = Installment::query()->whereIn('sale_id', $sales->pluck('id'))->with('sale:id,number')
            ->orderBy('due_date')->orderBy('number')->get()
            ->map(fn (Installment $i) => [
                'id' => $i->id,
                'sale' => $i->sale->number,
                'number' => $i->number,
                'due_date' => $i->due_date->toDateString(),
                'amount' => $i->amount,
                'paid_amount' => $i->paid_amount,
                'pending' => $i->pending(),
                'state' => bccomp($i->pending(), '0', 2) === 0 ? 'paid' : ($i->due_date->toDateString() < $today ? 'overdue' : 'pending'),
            ]);

        $sum = fn ($items, string $key) => $items->reduce(fn (string $t, array $i) => bcadd($t, (string) $i[$key], 2), '0');

        return [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'document' => strtoupper($customer->document_type).' '.$customer->document_number,
                'credit_limit' => $customer->credit_limit,
            ],
            'generated_on' => $today,
            'entries' => $rows,
            'installments' => $installments,
            'summary' => [
                'charged' => $sum($entries, 'charge'),
                'paid' => $sum($entries, 'payment'),
                'balance' => $balance,
                'overdue' => $installments->where('state', 'overdue')->reduce(fn (string $t, array $i) => bcadd($t, (string) $i['pending'], 2), '0'),
            ],
        ];
    }
}
