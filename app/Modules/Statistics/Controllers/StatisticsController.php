<?php

declare(strict_types=1);

namespace App\Modules\Statistics\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Statistics\Services\ForecastService;
use App\Modules\Statistics\Services\StatisticsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StatisticsController extends Controller
{
    public function __construct(private readonly StatisticsService $stats, private readonly ForecastService $forecast) {}

    public function index(Request $request): Response
    {
        $valid = fn (?string $d) => $d !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && strtotime($d) !== false;

        $to = $valid($request->query('to')) ? (string) $request->query('to') : now()->toDateString();
        $from = $valid($request->query('from')) ? (string) $request->query('from') : CarbonImmutable::parse($to)->subDays(89)->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $days = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to));
        $auto = $days > 400 ? 'month' : ($days > 90 ? 'week' : 'day');
        $group = in_array($request->query('group'), StatisticsService::GROUPS, true) ? (string) $request->query('group') : $auto;
        // Evita ejes enormes: más de ~400 puntos se agrupa más grueso.
        if ($group === 'day' && $days > 400) {
            $group = 'week';
        }
        $customerId = $request->integer('customer') ?: null;

        return Inertia::render('Statistics/Index', [
            'filters' => ['from' => $from, 'to' => $to, 'group' => $group, 'customer' => $customerId ? (string) $customerId : ''],
            'data' => $this->stats->build($from, $to, $group, $customerId),
            'forecast' => $this->forecast->readiness(),
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
