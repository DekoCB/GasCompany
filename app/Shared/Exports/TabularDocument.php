<?php

declare(strict_types=1);

namespace App\Shared\Exports;

use App\Models\CompanySetting;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entrega una tabla en CSV, Excel (xlsx) o PDF. Un solo punto para todos los
 * reportes: así la neutralización de fórmulas y el formato viven en un lugar.
 */
final class TabularDocument
{
    public const FORMATS = ['csv', 'xlsx', 'pdf'];

    /** Neutraliza celdas que un programa de hojas de cálculo interpretaría como fórmula. */
    public static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    /**
     * @param  array<string, string>  $columns  clave => encabezado
     * @param  list<array<string, string>>  $rows
     * @param  array<string, string>  $totals  clave => total
     * @param  list<string>  $moneyKeys  columnas monetarias (numéricas en Excel)
     * @param  list<array{0: string, 1: string}>  $meta  líneas "etiqueta: valor" bajo el título (solo PDF)
     */
    public static function download(
        string $format, string $title, string $filename, array $columns, array $rows,
        array $totals = [], array $moneyKeys = [], array $meta = [],
    ): Response {
        $keys = array_keys($columns);
        $totalRow = $totals ? array_map(fn (string $k, int $i) => array_key_exists($k, $totals) ? $totals[$k] : ($i === 0 ? 'Total' : ''), $keys, array_keys($keys)) : null;

        if ($format === 'pdf') {
            $company = CompanySetting::current();

            return Pdf::loadView('exports.table', [
                'title' => $title, 'company' => $company, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals,
                'moneyKeys' => $moneyKeys, 'meta' => $meta, 'generatedAt' => now()->format('d/m/Y H:i'),
            ])->setPaper('a4', count($columns) > 5 ? 'landscape' : 'portrait')->download("{$filename}.pdf");
        }

        $cell = fn (string $k, string $v) => in_array($k, $moneyKeys, true) && is_numeric($v) ? (float) $v : self::safe($v);
        $body = array_map(fn (array $row) => array_map(fn (string $k) => $cell($k, (string) ($row[$k] ?? '')), $keys), $rows);
        if ($totalRow) {
            $body[] = array_map(fn (string $k, $v) => $cell($k, (string) $v), $keys, $totalRow);
        }
        $headings = array_values($columns);

        if ($format === 'xlsx') {
            return Excel::download(new TabularExport($title, $headings, $body), "{$filename}.xlsx");
        }

        return response()->streamDownload(function () use ($headings, $body) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headings, ';');
            foreach ($body as $line) {
                fputcsv($out, array_map(fn ($v) => is_float($v) ? number_format($v, 2, '.', '') : $v, $line), ';');
            }
            fclose($out);
        }, "{$filename}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
