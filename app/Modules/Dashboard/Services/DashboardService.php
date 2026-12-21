<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Services;

use App\Models\User;
use App\Modules\CashRegister\Models\CashSession;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    /**
     * @return array<string, mixed> Solo las claves a las que el usuario tiene derecho.
     */
    public function for(User $user): array
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $kpis = [];

        if ($user->can('sales.view')) {
            $sum = fn (string $from) => bcadd((string) DB::table('sales')->where('status', 'completed')->where('sale_date', '>=', $from)->where('sale_date', '<=', $today)->sum('total'), '0', 2);
            $kpis['sales'] = ['today' => $sum($today), 'month' => $sum($monthStart), 'series' => $this->salesSeries($today)];
        }

        if ($user->can('collections.view')) {
            $kpis['collections'] = ['month' => bcadd((string) DB::table('collections')->where('status', 'active')
                ->whereBetween('collection_date', [$monthStart, $today])->sum('amount'), '0', 2)];
        }

        if ($user->can('credits.view')) {
            $row = DB::table('installments as i')->join('sales as s', 's.id', '=', 'i.sale_id')
                ->where('s.status', 'completed')->whereColumn('i.paid_amount', '<', 'i.amount')
                ->selectRaw('coalesce(sum(i.amount - i.paid_amount), 0) as pending, coalesce(sum(case when i.due_date < ? then i.amount - i.paid_amount else 0 end), 0) as overdue', [$today])
                ->first();
            $kpis['receivables'] = ['pending' => bcadd((string) $row->pending, '0', 2), 'overdue' => bcadd((string) $row->overdue, '0', 2)];
        }

        if ($user->can('inventory.view')) {
            $kpis['stock'] = ['low' => $this->lowStock()];
        }

        if ($user->can('cash_register.view')) {
            $open = CashSession::query()->where('status', CashSession::OPEN)->first();
            $kpis['cash'] = ['open' => $open !== null, 'since' => $open?->opened_at->toIso8601String()];
        }

        return $kpis;
    }

    /** Ventas vigentes de los últimos 7 días (incluye días sin ventas en 0). @return list<array{date: string, total: string}> */
    private function salesSeries(string $today): array
    {
        $from = now()->subDays(6)->toDateString();
        $byDay = DB::table('sales')->where('status', 'completed')->whereBetween('sale_date', [$from, $today])
            ->groupBy('sale_date')->selectRaw('sale_date, sum(total) as total')->pluck('total', 'sale_date');

        $series = [];
        for ($d = now()->subDays(6); $d->toDateString() <= $today; $d = $d->copy()->addDay()) {
            $key = $d->toDateString();
            $series[] = ['date' => $key, 'total' => bcadd((string) ($byDay[$key] ?? 0), '0', 2)];
        }

        return $series;
    }

    /** Productos inventariables activos con mínimo definido cuyo stock total llegó al mínimo. */
    private function lowStock(): int
    {
        return DB::table('products as p')->leftJoin('stock_levels as sl', 'sl.product_id', '=', 'p.id')
            ->where('p.is_inventoried', true)->where('p.is_active', true)->where('p.min_stock', '>', 0)
            ->groupBy('p.id', 'p.min_stock')->havingRaw('coalesce(sum(sl.quantity), 0) <= p.min_stock')
            ->get(['p.id'])->count();
    }
}
