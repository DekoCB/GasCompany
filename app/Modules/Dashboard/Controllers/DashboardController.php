<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Dashboard\Services\DashboardService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Panel de entrada. Los indicadores se calculan con datos reales y cada bloque
 * solo se incluye si el usuario tiene el permiso del módulo que lo alimenta.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard): Response
    {
        return Inertia::render('Dashboard/Index', ['kpis' => $dashboard->for($request->user())]);
    }
}
