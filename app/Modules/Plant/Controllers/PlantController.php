<?php

declare(strict_types=1);

namespace App\Modules\Plant\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Plant\Models\GlpReceipt;
use App\Modules\Plant\Models\PlantClosing;
use App\Modules\Plant\Services\PlantReportService;
use App\Modules\Suppliers\Models\Supplier;
use App\Shared\Exports\TabularDocument;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PlantController extends Controller
{
    public function __construct(private readonly PlantReportService $report, private readonly AuditLogger $audit) {}

    private function date(Request $request): string
    {
        $date = (string) $request->query('date', now()->toDateString());

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && strtotime($date) !== false ? $date : now()->toDateString();
    }

    public function report(Request $request): Response
    {
        $date = $this->date($request);

        return Inertia::render('Plant/Report', ['report' => $this->report->day($date)]);
    }

    public function saveClosing(Request $request): RedirectResponse
    {
        $pct = ['nullable', 'numeric', 'min:0', 'max:100'];
        $data = $request->validate([
            'closing_date' => ['required', 'date', 'before_or_equal:today'],
            'tank1_start_pct' => $pct, 'tank1_end_pct' => $pct, 'tank2_start_pct' => $pct, 'tank2_end_pct' => $pct,
            'counted_kg' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['counted_kg' => 'conteo final', 'closing_date' => 'fecha']);

        $closing = PlantClosing::query()->firstOrNew(['closing_date' => $data['closing_date']]);
        $closing->fill($data)->forceFill(['updated_by' => $request->user()->id])->save();
        $this->audit->log('plant.closing', "Cierre de planta {$data['closing_date']} guardado", $closing, [], $request->user());

        return back()->with('success', 'Lecturas y conteo del día guardados.');
    }

    public function export(Request $request): HttpResponse
    {
        $format = $request->validate(['format' => ['nullable', Rule::in(TabularDocument::FORMATS)]])['format'] ?? 'xlsx';
        $date = $this->date($request);
        $r = $this->report->day($date);
        $f = fn ($v, int $d = 2) => number_format((float) $v, $d, '.', '');

        $columns = ['number' => 'CI / N.º', 'plate' => 'Placa', 'customer' => 'Cliente', 'detail' => 'Balones', 'kilos' => 'GLP kg', 'price' => 'P.V. S/kg', 'total' => 'Importe', 'type' => 'Condición', 'paid' => 'Pagó', 'balance' => 'Saldo'];
        $rows = array_map(fn ($s) => [
            'number' => $s['number'].($s['annulled'] ? ' (ANULADO)' : ''), 'plate' => (string) $s['plate'], 'customer' => $s['customer'], 'detail' => $s['detail'],
            'kilos' => $f($s['kilos']), 'price' => $s['price_kg'] ? $f($s['price_kg'], 3) : '', 'total' => $f($s['total']),
            'type' => $s['payment_type'] === 'cash' ? 'Contado' : 'Crédito', 'paid' => $f($s['paid']), 'balance' => $f($s['balance']),
        ], $r['sales']);

        $g = $r['glp'];
        $meta = [
            ['Fecha', date('d/m/Y', strtotime($date))],
            ['GLP existencia inicial (kg)', $f($g['opening'], 0)], ['Compra GLP (kg)', $f($g['received'], 0)], ['Vendido (kg)', $f($g['sold'], 0)],
            ['Merma (kg)', $f($g['merma'], 1)], ['GLP existencia final (kg)', $f($g['closing'], 0)],
            ['Efectivo', $f($r['cashbox']['cash'])], ['Depósitos/transferencias', $f($r['cashbox']['bank'])], ['Vales FISE', $f($r['cashbox']['fise'])],
            ['Egresos', $f($r['cashbox']['expenses'])], ['Saldo de deuda de clientes', $f($r['totals']['debt'])],
        ];
        foreach ($r['cylinders'] as $c) {
            $meta[] = [$c['name'], 'Llenos '.(int) $c['filled_out'].' · Vacíos recibidos '.(int) $c['empties_in'].' · Vendidos '.(int) $c['empties_sold'].' · Prestados '.(int) $c['loaned']];
        }

        $this->audit->log('list.exported', 'Reporte diario de planta exportado', null, ['date' => $date, 'format' => $format], $request->user());

        return TabularDocument::download($format, 'Reporte diario de planta', 'reporte-planta-'.str_replace('-', '', $date), $columns, $rows,
            ['kilos' => $f($r['totals']['kilos']), 'total' => $f($r['totals']['sales_total'])], ['kilos', 'total', 'paid', 'balance', 'price'], $meta);
    }

    // ---- Compras de GLP --------------------------------------------------------------
    public function receipts(): Response
    {
        $list = GlpReceipt::query()->with('supplier:id,name')->orderByDesc('receipt_date')->orderByDesc('id')->limit(100)->get()->map(fn (GlpReceipt $g) => [
            'id' => $g->id, 'date' => $g->receipt_date->toDateString(), 'supplier' => $g->supplier?->name, 'guide_number' => $g->guide_number, 'plate' => $g->plate,
            'kilos_bought' => $g->kilos_bought, 'kilos_loaded' => $g->kilos_loaded, 'price_per_ton' => $g->price_per_ton, 'amount' => $g->amount,
            'status' => $g->status, 'annul_reason' => $g->annul_reason,
        ]);

        return Inertia::render('Plant/Receipts', [
            'receipts' => $list,
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'stock' => $this->report->glpOpening(now()->addDay()->toDateString()),
        ]);
    }

    public function storeReceipt(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'receipt_date' => ['required', 'date', 'before_or_equal:today'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')],
            'guide_number' => ['nullable', 'string', 'max:30'],
            'plate' => ['nullable', 'string', 'max:15'],
            'kilos_bought' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'kilos_loaded' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'price_per_ton' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:300'],
        ], [], ['receipt_date' => 'fecha', 'kilos_loaded' => 'kilos cargados', 'kilos_bought' => 'kilos comprados', 'price_per_ton' => 'precio por tonelada']);

        $data['kilos_bought'] = $data['kilos_bought'] ?? $data['kilos_loaded'];
        $data['plate'] = isset($data['plate']) ? strtoupper($data['plate']) : null;
        $data['amount'] = isset($data['price_per_ton']) ? bcadd(bcdiv(bcmul((string) $data['kilos_loaded'], (string) $data['price_per_ton'], 6), '1000', 6), '0.005', 2) : 0;

        $receipt = new GlpReceipt($data);
        $receipt->forceFill(['created_by' => $request->user()->id, 'status' => GlpReceipt::ACTIVE])->save();
        $this->audit->log('glp.received', "Compra de GLP registrada ({$data['kilos_loaded']} kg)", $receipt, [], $request->user());

        return back()->with('success', 'Compra de GLP registrada; la existencia se actualizó.');
    }

    public function annulReceipt(Request $request, GlpReceipt $receipt): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], [], ['reason' => 'motivo']);
        $receipt->forceFill(['status' => GlpReceipt::ANNULLED, 'annul_reason' => $data['reason']])->save();
        $this->audit->log('glp.annulled', 'Compra de GLP anulada', $receipt, ['reason' => $data['reason']], $request->user());

        return back()->with('success', 'Compra de GLP anulada.');
    }

    // ---- Kardex de cilindros -----------------------------------------------------------
    public function kardex(Request $request): Response
    {
        $from = (string) $request->query('from', now()->startOfMonth()->toDateString());
        $to = (string) $request->query('to', now()->toDateString());
        $customerId = $request->integer('customer') ?: null;

        $movements = DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')->join('products as p', 'p.id', '=', 'i.product_id')
            ->join('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.status', 'completed')->where('p.weight_kg', '>=', 3)->whereBetween('s.sale_date', [$from, $to])
            ->when($customerId, fn ($q) => $q->where('s.customer_id', $customerId))
            ->orderBy('s.sale_date')->orderBy('s.id')
            ->get(['s.sale_date as date', 's.number', 's.plate', 'c.name as customer', 'p.name as product', 'p.weight_kg', 'i.quantity as filled_out', 'i.empties_in', 'i.empties_sold', 'i.loaned'])
            ->map(fn ($r) => (array) $r)->all();

        $signed = \App\Modules\Containers\Models\ContainerMovement::SIGNED_SUM;
        $balances = DB::table('container_movements as m')->join('customers as c', 'c.id', '=', 'm.customer_id')->join('products as p', 'p.id', '=', 'm.product_id')
            ->when($customerId, fn ($q) => $q->where('m.customer_id', $customerId))
            ->groupBy('c.id', 'c.name', 'p.id', 'p.name')->havingRaw("{$signed} <> 0")->orderBy('c.name')->orderBy('p.name')
            ->selectRaw("c.name as customer, p.name as product, {$signed} as balance")->get();

        $stock = DB::table('stock_levels as l')->join('products as p', 'p.id', '=', 'l.product_id')->where('p.weight_kg', '>=', 3)
            ->groupBy('p.id', 'p.name', 'p.weight_kg')->orderBy('p.weight_kg')->selectRaw('p.name, p.weight_kg, sum(l.quantity) as qty')->get();

        return Inertia::render('Plant/Kardex', [
            'movements' => $movements, 'balances' => $balances, 'stock' => $stock,
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'filters' => ['from' => $from, 'to' => $to, 'customer' => $customerId ? (string) $customerId : ''],
        ]);
    }
}
