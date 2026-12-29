<?php

declare(strict_types=1);

namespace App\Modules\Statistics\Services;

use Illuminate\Support\Facades\DB;

/**
 * ENTORNO PREPARADO para el punto 4 (proyecciones, estacionalidad, desviaciones y Pareto).
 *
 * Todavía no calcula nada: con pocos meses de datos reales un pronóstico no es confiable.
 * Lo que sí deja listo:
 *  - readiness(): cuánta historia hay y cuánta se necesita (parámetro `stats.forecast_min_months`);
 *  - monthlyKilos(): la serie mensual de kilos vendidos, que es la entrada de cualquier modelo;
 *  - ANALYSES: catálogo de análisis previstos, con la historia mínima de cada uno.
 *
 * Para desarrollarlo después: implementar los métodos de `run()` (uno por clave de ANALYSES),
 * devolver la misma forma `['periods' => [...], 'series' => [...]]` que usa la pantalla,
 * y cambiar `implemented` a true en el catálogo. La pestaña "Proyecciones" ya los muestra sola.
 */
class ForecastService
{
    /** clave => [título, descripción, meses mínimos, implementado] */
    public const ANALYSES = [
        'forecast' => ['Proyección de ventas', 'Kilos de GLP esperados para los próximos meses según el historial.', 12, false],
        'seasonality' => ['Estacionalidad', 'Meses de mayor y menor demanda a lo largo del año.', 24, false],
        'outliers' => ['Días fuera de lo normal', 'Promedio y desviación para detectar picos o caídas atípicas.', 3, false],
        'pareto' => ['Pareto de clientes (ABC)', 'Qué pocos clientes concentran la mayor parte de la venta.', 3, false],
    ];

    public function minMonths(): int
    {
        return (int) \App\Models\SystemParameter::value('stats.forecast_min_months', 12);
    }

    /** Serie mensual de kilos vendidos (ventas vigentes). @return list<array{month: string, kilos: float}> */
    public function monthlyKilos(): array
    {
        return DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')->where('s.status', 'completed')
            ->groupBy('m')->orderBy('m')->selectRaw("DATE_FORMAT(s.sale_date, '%Y-%m') as m, sum(i.kilos) as k")->get()
            ->map(fn ($r) => ['month' => $r->m, 'kilos' => round((float) $r->k, 1)])->all();
    }

    /** @return array<string, mixed> */
    public function readiness(): array
    {
        $series = $this->monthlyKilos();
        $first = DB::table('sales')->where('status', 'completed')->min('sale_date');
        $months = $first ? (int) floor(\Carbon\CarbonImmutable::parse($first)->diffInMonths(now()) + 1) : 0;

        return [
            'months_available' => $months,
            'min_months' => $this->minMonths(),
            'first_sale' => $first,
            'ready' => $months >= $this->minMonths(),
            'monthly_kilos' => $series,
            'analyses' => collect(self::ANALYSES)->map(fn ($a, $key) => [
                'key' => $key, 'title' => $a[0], 'description' => $a[1], 'min_months' => $a[2], 'implemented' => $a[3],
                'enough_data' => $months >= $a[2],
            ])->values()->all(),
        ];
    }

    /**
     * Punto de entrada de los análisis futuros. Devuelve null mientras no estén implementados
     * o falte historia, para que la pantalla muestre "pendiente" en vez de un número engañoso.
     *
     * @return array<string, mixed>|null
     */
    public function run(string $analysis): ?array
    {
        $def = self::ANALYSES[$analysis] ?? null;
        if ($def === null || ! $def[3] || ! $this->readiness()['ready']) {
            return null;
        }

        return null; // Implementar aquí, un método por análisis.
    }
}
