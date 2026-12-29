<?php

declare(strict_types=1);

namespace App\Modules\Statistics\Services;

use App\Models\SystemParameter;
use App\Modules\Containers\Models\ContainerMovement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Series para las curvas de la pantalla de Estadísticas: tendencias, clientes y balones, merma y existencia.
 * Todas las series comparten el mismo eje de períodos (inicio de día, semana o mes) para poder dibujarlas juntas.
 */
class StatisticsService
{
    public const GROUPS = ['day', 'week', 'month'];

    /** Sentencia SQL que lleva una fecha al inicio de su período. */
    private function bucketSql(string $col, string $group): string
    {
        return match ($group) {
            'week' => "DATE_SUB({$col}, INTERVAL WEEKDAY({$col}) DAY)",
            'month' => "DATE_FORMAT({$col}, '%Y-%m-01')",
            default => "DATE({$col})",
        };
    }

    /** @return list<string> inicios de período entre dos fechas */
    public function periods(string $from, string $to, string $group): array
    {
        $cursor = CarbonImmutable::parse($from);
        $cursor = match ($group) {
            'week' => $cursor->startOfWeek(),
            'month' => $cursor->startOfMonth(),
            default => $cursor,
        };
        $end = CarbonImmutable::parse($to);
        $out = [];
        while ($cursor <= $end && count($out) < 800) {
            $out[] = $cursor->toDateString();
            $cursor = match ($group) {
                'week' => $cursor->addWeek(),
                'month' => $cursor->addMonth(),
                default => $cursor->addDay(),
            };
        }

        return $out;
    }

    /**
     * Alinea filas (bucket, value) al eje de períodos, con 0 donde no hay datos.
     *
     * @param  iterable<object>  $rows
     * @param  list<string>  $periods
     * @return list<float>
     */
    private function align(iterable $rows, array $periods, string $key = 'v'): array
    {
        $map = [];
        foreach ($rows as $r) {
            $map[substr((string) $r->b, 0, 10)] = (float) $r->{$key};
        }

        return array_map(fn (string $p) => round($map[$p] ?? 0.0, 3), $periods);
    }

    /** @return array<string, mixed> */
    public function build(string $from, string $to, string $group, ?int $customerId): array
    {
        $periods = $this->periods($from, $to, $group);

        return [
            'periods' => $periods,
            'group' => $group,
            'trends' => $this->trends($from, $to, $group, $customerId, $periods),
            'customers' => $this->customers($from, $to, $group, $customerId, $periods),
            'merma' => $this->merma($from, $to, $group, $periods),
        ];
    }

    // =================================================================================
    // 1. Tendencias en el tiempo
    // =================================================================================
    /** @param list<string> $periods @return array<string, mixed> */
    private function trends(string $from, string $to, string $group, ?int $customerId, array $periods): array
    {
        $sb = $this->bucketSql('s.sale_date', $group);
        $sales = fn () => DB::table('sales as s')->where('s.status', 'completed')->whereBetween('s.sale_date', [$from, $to])
            ->when($customerId, fn ($q) => $q->where('s.customer_id', $customerId))->groupBy('b')->orderBy('b');

        $kilos = DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')->where('s.status', 'completed')
            ->whereBetween('s.sale_date', [$from, $to])->when($customerId, fn ($q) => $q->where('s.customer_id', $customerId))
            ->groupBy('b')->selectRaw("{$sb} as b, sum(i.kilos) as v")->get();
        $price = DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')->where('s.status', 'completed')->where('i.kilos', '>', 0)
            ->whereBetween('s.sale_date', [$from, $to])->when($customerId, fn ($q) => $q->where('s.customer_id', $customerId))
            ->groupBy('b')->selectRaw("{$sb} as b, sum(i.line_total) / sum(i.kilos) as v")->get();
        $cash = $sales()->where('s.payment_type', 'cash')->selectRaw("{$sb} as b, sum(s.total) as v")->get();
        $credit = $sales()->where('s.payment_type', 'credit')->selectRaw("{$sb} as b, sum(s.total) as v")->get();

        $cb = $this->bucketSql('co.collection_date', $group);
        $collections = DB::table('collections as co')->join('sales as s', 's.id', '=', 'co.sale_id')->where('co.status', 'active')->whereBetween('co.collection_date', [$from, $to])
            ->when($customerId, fn ($q) => $q->where('co.customer_id', $customerId))->groupBy('b')
            ->selectRaw("{$cb} as b, sum(co.amount) as v")->get();

        // Saldo de deuda al cierre de cada período: ventas a crédito acumuladas − cobranzas acumuladas.
        $debt = [];
        foreach ($periods as $i => $p) {
            $end = ($periods[$i + 1] ?? null) ? CarbonImmutable::parse($periods[$i + 1])->subDay()->toDateString() : $to;
            $end = min($end, $to);
            $cr = (float) DB::table('sales')->where('status', 'completed')->where('payment_type', 'credit')->where('sale_date', '<=', $end)
                ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))->sum('total');
            $co = (float) DB::table('collections')->where('status', 'active')->where('collection_date', '<=', $end)
                ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))->sum('amount');
            $debt[] = round($cr - $co, 2);
        }

        // Caja: ingresos (efectivo, banco, FISE) y egresos por período, y saldo en efectivo acumulado.
        $inCash = $this->align(DB::table('sales as s')->where('s.status', 'completed')->where('s.payment_type', 'cash')->whereBetween('s.sale_date', [$from, $to])->groupBy('b')->selectRaw("{$sb} as b, sum(s.pay_cash) as v")->get(), $periods);
        $colCash = $this->align(DB::table('collections as co')->where('co.status', 'active')->whereBetween('co.collection_date', [$from, $to])->groupBy('b')->selectRaw("{$cb} as b, sum(co.cash_amount) as v")->get(), $periods);
        $eb = $this->bucketSql('m.created_at', $group);
        $out = $this->align(DB::table('cash_movements as m')->where('m.type', 'expense')->where('m.status', 'active')->whereBetween(DB::raw('DATE(m.created_at)'), [$from, $to])->groupBy('b')->selectRaw("{$eb} as b, sum(m.amount) as v")->get(), $periods);
        $income = array_map(fn ($a, $b) => round($a + $b, 2), $inCash, $colCash);
        $running = 0.0;
        $acc = [];
        foreach ($income as $i => $v) {
            $running += $v - $out[$i];
            $acc[] = round($running, 2);
        }

        return [
            'kilos' => $this->align($kilos, $periods),
            // Sin ventas en el período no hay precio: null para que la curva no caiga a cero.
            'price_per_kg' => array_map(fn ($v) => $v > 0 ? $v : null, $this->align($price, $periods)),
            'cash_sales' => $this->align($cash, $periods),
            'credit_sales' => $this->align($credit, $periods),
            'collections' => $this->align($collections, $periods),
            'debt' => $debt,
            'cash_income' => $income, 'cash_expense' => $out, 'cash_balance' => $acc,
        ];
    }

    // =================================================================================
    // 2. Clientes y tipos de balón
    // =================================================================================
    /** @param list<string> $periods @return array<string, mixed> */
    private function customers(string $from, string $to, string $group, ?int $customerId, array $periods): array
    {
        $sb = $this->bucketSql('s.sale_date', $group);
        $base = fn () => DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')->where('s.status', 'completed')->whereBetween('s.sale_date', [$from, $to]);

        $top = $base()->join('customers as c', 'c.id', '=', 's.customer_id')->groupBy('c.id', 'c.name')->orderByDesc('k')->limit(10)
            ->selectRaw('c.id, c.name, sum(i.kilos) as k, sum(i.line_total) as amount')->get();

        $topSeries = [];
        foreach ($top->take(5) as $c) {
            $rows = $base()->where('s.customer_id', $c->id)->groupBy('b')->selectRaw("{$sb} as b, sum(i.kilos) as v")->get();
            $topSeries[] = ['label' => $c->name, 'data' => $this->align($rows, $periods)];
        }

        // Variación: primera mitad del rango contra la segunda mitad, por cliente.
        $mid = CarbonImmutable::parse($from)->addDays((int) floor(CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) / 2))->toDateString();
        $half = fn (string $a, string $b) => $base()->whereBetween('s.sale_date', [$a, $b])->groupBy('s.customer_id')->selectRaw('s.customer_id, sum(i.kilos) as k')->pluck('k', 'customer_id');
        $first = $half($from, $mid);
        $second = $half(CarbonImmutable::parse($mid)->addDay()->toDateString(), $to);
        $names = DB::table('customers')->pluck('name', 'id');
        $variation = collect($first->keys()->merge($second->keys())->unique())->map(function ($id) use ($first, $second, $names) {
            $a = (float) ($first[$id] ?? 0);
            $b = (float) ($second[$id] ?? 0);

            return ['customer' => $names[$id] ?? '#'.$id, 'first' => round($a, 1), 'second' => round($b, 1), 'change' => $a > 0 ? round(($b - $a) / $a * 100, 1) : null, 'lost' => $a > 0 && $b == 0.0];
        })->filter(fn ($r) => $r['first'] + $r['second'] > 0)->sortByDesc(fn ($r) => abs($r['second'] - $r['first']))->take(12)->values()->all();

        // Kilos por tipo de balón (solo envases de 3 kg o más).
        $types = $base()->join('products as p', 'p.id', '=', 'i.product_id')->where('p.weight_kg', '>=', 3)
            ->when($customerId, fn ($q) => $q->where('s.customer_id', $customerId))
            ->groupBy('p.id', 'p.name', 'p.weight_kg')->orderBy('p.weight_kg')->selectRaw('p.id, p.name, sum(i.quantity) as units')->get();
        $typeSeries = [];
        foreach ($types as $t) {
            $rows = $base()->where('i.product_id', $t->id)->when($customerId, fn ($q) => $q->where('s.customer_id', $customerId))->groupBy('b')->selectRaw("{$sb} as b, sum(i.quantity) as v")->get();
            $typeSeries[] = ['label' => $t->name, 'data' => $this->align($rows, $periods), 'units' => (float) $t->units];
        }

        // Rotación de envases: préstamos, devoluciones y saldo en poder de clientes.
        $mb = $this->bucketSql('m.movement_date', $group);
        $mv = fn (string $type) => DB::table('container_movements as m')->where('m.type', $type)->whereBetween('m.movement_date', [$from, $to])
            ->when($customerId, fn ($q) => $q->where('m.customer_id', $customerId))->groupBy('b')->selectRaw("{$mb} as b, sum(m.quantity) as v")->get();
        $loans = $this->align($mv(ContainerMovement::LOAN), $periods);
        $returns = $this->align($mv(ContainerMovement::RETURN), $periods);
        $before = (float) DB::table('container_movements')->where('movement_date', '<', $from)->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->selectRaw("coalesce(sum(case when type = 'loan' then quantity else -quantity end), 0) as v")->value('v');
        $balance = [];
        foreach ($loans as $i => $l) {
            $before += $l - $returns[$i];
            $balance[] = $before;
        }
        $totalLoans = array_sum($loans);

        return [
            'top' => $top->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'kilos' => round((float) $c->k, 1), 'amount' => round((float) $c->amount, 2)])->all(),
            'top_series' => $topSeries,
            'variation' => $variation,
            'types' => $typeSeries,
            'containers' => ['loans' => $loans, 'returns' => $returns, 'balance' => $balance, 'return_rate' => $totalLoans > 0 ? round(array_sum($returns) / $totalLoans * 100, 1) : null],
        ];
    }

    // =================================================================================
    // 3. Merma y existencia de GLP
    // =================================================================================
    /** @param list<string> $periods @return array<string, mixed> */
    private function merma(string $from, string $to, string $group, array $periods): array
    {
        $rate = (float) SystemParameter::value('glp.merma_g_per_kg', 5);
        $opening = (float) SystemParameter::value('glp.opening_kg', 0);

        $recvBefore = (float) DB::table('glp_receipts')->where('status', 'active')->where('receipt_date', '<', $from)->sum('kilos_loaded');
        $soldBefore = (float) DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')->where('s.status', 'completed')->where('s.sale_date', '<', $from)->sum('i.kilos');
        $stock = $opening + $recvBefore - $soldBefore * (1 + $rate / 1000);

        $rb = $this->bucketSql('receipt_date', $group);
        $received = $this->align(DB::table('glp_receipts')->where('status', 'active')->whereBetween('receipt_date', [$from, $to])->groupBy('b')->selectRaw("{$rb} as b, sum(kilos_loaded) as v")->get(), $periods);
        $sb = $this->bucketSql('s.sale_date', $group);
        $sold = $this->align(DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')->where('s.status', 'completed')->whereBetween('s.sale_date', [$from, $to])->groupBy('b')->selectRaw("{$sb} as b, sum(i.kilos) as v")->get(), $periods);

        $existence = [];
        $mermaSeries = [];
        $mermaCum = 0.0;
        foreach ($periods as $i => $p) {
            $m = $sold[$i] * $rate / 1000;
            $mermaCum += $m;
            $stock += $received[$i] - $sold[$i] - $m;
            $existence[] = round($stock, 1);
            $mermaSeries[] = round($m, 2);
        }

        // Diferencias entre el conteo final registrado y la existencia calculada de ese día.
        $report = app(\App\Modules\Plant\Services\PlantReportService::class);
        $diffs = DB::table('plant_closings')->whereNotNull('counted_kg')->whereBetween('closing_date', [$from, $to])->orderBy('closing_date')->get(['closing_date', 'counted_kg'])
            ->map(function ($c) use ($report) {
                $day = $report->day((string) $c->closing_date);
                $calc = (float) $day['glp']['closing'];

                return ['date' => (string) $c->closing_date, 'counted' => (float) $c->counted_kg, 'calculated' => round($calc, 1), 'difference' => round((float) $c->counted_kg - $calc, 1),
                    'pct' => $calc > 0 ? round(((float) $c->counted_kg - $calc) / $calc * 100, 2) : null];
            })->all();

        $soldTotal = array_sum($sold);

        return [
            'rate' => $rate, 'existence' => $existence, 'received' => $received, 'sold' => $sold, 'merma' => $mermaSeries,
            'totals' => ['sold' => round($soldTotal, 1), 'received' => round(array_sum($received), 1), 'merma' => round($mermaCum, 1)],
            'differences' => $diffs,
        ];
    }
}
