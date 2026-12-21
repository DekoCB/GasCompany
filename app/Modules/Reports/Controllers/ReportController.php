<?php

declare(strict_types=1);

namespace App\Modules\Reports\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reports\Services\ReportService;
use App\Shared\Exports\TabularDocument;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports, private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        [$type, $from, $to] = $this->params($request);

        return Inertia::render('Reports/Index', [
            'types' => collect(ReportService::TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'filters' => ['type' => $type, 'from' => $from, 'to' => $to],
            'report' => $this->reports->run($type, $from, $to),
            'dated' => ReportService::DATED,
        ]);
    }

    /** Exportación en CSV, Excel o PDF (según `format`). La neutralización de fórmulas vive en TabularDocument. */
    public function export(Request $request): HttpResponse
    {
        [$type, $from, $to] = $this->params($request);
        $format = $request->validate(['format' => ['nullable', Rule::in(TabularDocument::FORMATS)]], [], ['format' => 'formato'])['format'] ?? 'csv';
        $report = $this->reports->run($type, $from, $to);

        $this->audit->log('report.exported', 'Reporte exportado: '.ReportService::TYPES[$type], null, ['type' => $type, 'from' => $from, 'to' => $to, 'format' => $format], $request->user());

        $date = fn (string $d) => date('d/m/Y', strtotime($d));
        $meta = in_array($type, ReportService::DATED, true) ? [['Período', $date($from).' al '.$date($to)]] : [['Al', now()->format('d/m/Y')]];

        return TabularDocument::download(
            $format, ReportService::TYPES[$type], "reporte-{$type}-".now()->format('Ymd'),
            $report['columns'], $report['rows'], $report['totals'], ReportService::MONEY_KEYS, $meta,
        );
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function params(Request $request): array
    {
        $data = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(ReportService::TYPES))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [], ['from' => 'desde', 'to' => 'hasta']);

        return [
            $data['type'] ?? 'sales',
            $data['from'] ?? now()->startOfMonth()->toDateString(),
            $data['to'] ?? now()->toDateString(),
        ];
    }
}
