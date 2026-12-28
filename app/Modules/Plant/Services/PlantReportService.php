<?php

declare(strict_types=1);

namespace App\Modules\Plant\Services;

use App\Models\SystemParameter;
use App\Modules\Plant\Models\GlpReceipt;
use App\Modules\Plant\Models\PlantClosing;
use Illuminate\Support\Facades\DB;

/** Cálculos del reporte diario de planta: existencia de GLP, ventas (CI), cilindros, cobranzas y caja. */
class PlantReportService
{
    /** Kilos vendidos hasta antes de la fecha (ventas vigentes). */
    private function soldBefore(string $date): string
    {
        return (string) DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')
            ->where('s.status', 'completed')->where('s.sale_date', '<', $date)->sum('i.kilos');
    }

    /** Existencia de GLP (kg) al inicio del día, calculada: inicial + compras − vendido − merma. */
    public function glpOpening(string $date): string
    {
        $merma = (string) SystemParameter::value('glp.merma_g_per_kg', 5);
        $opening = (string) SystemParameter::value('glp.opening_kg', 0);
        $received = (string) GlpReceipt::query()->where('status', GlpReceipt::ACTIVE)->where('receipt_date', '<', $date)->sum('kilos_loaded');
        $sold = $this->soldBefore($date);
        $mermaKg = bcdiv(bcmul($sold, $merma, 6), '1000', 3);

        return bcsub(bcsub(bcadd($opening, $received, 3), $sold, 3), $mermaKg, 3);
    }

    /** @return array<string, mixed> */
    public function day(string $date): array
    {
        $merma = (string) SystemParameter::value('glp.merma_g_per_kg', 5);

        // ---- Ventas del día (hojas de Control Interno) -----------------------------
        $sales = DB::table('sales as s')->join('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.sale_date', $date)->orderBy('s.id')
            ->get(['s.id', 's.number', 's.plate', 's.status', 's.payment_type', 's.total', 's.pay_cash', 's.pay_bank', 's.pay_fise', 'c.name as customer']);
        $lines = DB::table('sale_items as i')->join('products as p', 'p.id', '=', 'i.product_id')
            ->whereIn('i.sale_id', $sales->pluck('id'))
            ->get(['i.sale_id', 'p.name', 'i.quantity', 'i.kilos', 'i.empties_in', 'i.empties_sold', 'i.loaned'])->groupBy('sale_id');
        $paidInstallments = DB::table('installments')->whereIn('sale_id', $sales->pluck('id'))->groupBy('sale_id')->selectRaw('sale_id, sum(paid_amount) as paid')->pluck('paid', 'sale_id');

        $rows = [];
        $kilos = '0';
        $contado = '0';
        $credito = '0';
        foreach ($sales as $s) {
            $items = $lines->get($s->id, collect());
            $k = (string) $items->sum('kilos');
            $annulled = $s->status === 'annulled';
            $paid = $s->payment_type === 'cash' ? (string) $s->total : (string) ($paidInstallments[$s->id] ?? 0);
            if (! $annulled) {
                $kilos = bcadd($kilos, $k, 3);
                $s->payment_type === 'cash' ? $contado = bcadd($contado, (string) $s->total, 2) : $credito = bcadd($credito, (string) $s->total, 2);
            }
            $rows[] = [
                'id' => $s->id, 'number' => $s->number, 'plate' => $s->plate, 'customer' => $s->customer, 'annulled' => $annulled,
                'detail' => $items->map(fn ($i) => rtrim(rtrim((string) $i->quantity, '0'), '.').' × '.$i->name)->implode(', '),
                'kilos' => $k, 'total' => (string) $s->total,
                'price_kg' => (float) $k > 0 ? bcdiv((string) $s->total, $k, 4) : null,
                'payment_type' => $s->payment_type, 'paid' => $annulled ? '0.00' : bcadd($paid, '0', 2),
                'balance' => $annulled ? '0.00' : bcsub((string) $s->total, $paid, 2),
            ];
        }

        // ---- Cilindros del día por tipo ----------------------------------------------
        $cylinders = DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')->join('products as p', 'p.id', '=', 'i.product_id')
            ->where('s.status', 'completed')->where('s.sale_date', $date)->where('p.weight_kg', '>=', 3)
            ->groupBy('p.id', 'p.name', 'p.weight_kg')->orderBy('p.weight_kg')
            ->selectRaw('p.id, p.name, p.weight_kg, sum(i.quantity) as filled_out, sum(i.empties_in) as empties_in, sum(i.empties_sold) as empties_sold, sum(i.loaned) as loaned')
            ->get()->map(fn ($r) => (array) $r)->all();

        // ---- Cobranzas del día --------------------------------------------------------
        $collections = DB::table('collections as co')->join('customers as c', 'c.id', '=', 'co.customer_id')->join('sales as s', 's.id', '=', 'co.sale_id')
            ->where('co.collection_date', $date)->where('co.status', 'active')->orderBy('co.id')
            ->get(['co.number', 'c.name as customer', 's.number as sale', 'co.cash_amount', 'co.bank_amount', 'co.fise_amount', 'co.bank', 'co.amount'])
            ->map(fn ($r) => (array) $r)->all();

        // ---- Caja del día ----------------------------------------------------------------
        $activeCash = fn (string $col) => (string) DB::table('sales')->where('sale_date', $date)->where('status', 'completed')->where('payment_type', 'cash')->sum($col);
        $cash = bcadd($activeCash('pay_cash'), (string) collect($collections)->sum('cash_amount'), 2);
        $bank = bcadd($activeCash('pay_bank'), (string) collect($collections)->sum('bank_amount'), 2);
        $fise = bcadd($activeCash('pay_fise'), (string) collect($collections)->sum('fise_amount'), 2);
        $expenses = (string) DB::table('cash_movements')->where('type', 'expense')->where('status', 'active')->whereDate('created_at', $date)->sum('amount');

        // ---- GLP ------------------------------------------------------------------------------
        $opening = $this->glpOpening($date);
        $received = DB::table('glp_receipts')->where('status', 'active')->where('receipt_date', $date)->get(['kilos_loaded', 'amount']);
        $receivedKg = (string) $received->sum('kilos_loaded');
        $mermaKg = bcdiv(bcmul($kilos, $merma, 6), '1000', 3);
        $closingKg = bcsub(bcsub(bcadd($opening, $receivedKg, 3), $kilos, 3), $mermaKg, 3);
        $closing = PlantClosing::query()->where('closing_date', $date)->first();

        $debt = (string) DB::table('installments as i')->join('sales as s', 's.id', '=', 'i.sale_id')->where('s.status', 'completed')->sum(DB::raw('i.amount - i.paid_amount'));

        return [
            'date' => $date,
            'glp' => [
                'opening' => bcadd($opening, '0', 3), 'received' => bcadd($receivedKg, '0', 3), 'sold' => bcadd($kilos, '0', 3), 'merma' => $mermaKg, 'closing' => $closingKg,
                'merma_rate' => $merma,
                'counted' => $closing?->counted_kg, 'difference' => $closing?->counted_kg !== null ? bcsub((string) $closing->counted_kg, $closingKg, 3) : null,
            ],
            'closing' => $closing ? $closing->only(['tank1_start_pct', 'tank1_end_pct', 'tank2_start_pct', 'tank2_end_pct', 'counted_kg', 'notes']) : null,
            'sales' => $rows, 'cylinders' => $cylinders, 'collections' => $collections,
            'totals' => ['kilos' => $kilos, 'contado' => $contado, 'credito' => $credito, 'sales_total' => bcadd($contado, $credito, 2), 'debt' => bcadd($debt, '0', 2)],
            'cashbox' => ['cash' => $cash, 'bank' => $bank, 'fise' => $fise, 'expenses' => bcadd($expenses, '0', 2), 'cash_net' => bcsub($cash, $expenses, 2), 'income' => bcadd(bcadd($cash, $bank, 2), $fise, 2)],
        ];
    }
}
