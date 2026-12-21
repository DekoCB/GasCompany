<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
    h1 { font-size: 16px; margin: 0 0 2px; }
    .company { color: #6b7280; margin-bottom: 10px; }
    .meta { margin-bottom: 10px; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #1e3a5f; color: #fff; text-align: left; padding: 5px; font-size: 9px; }
    td { padding: 4px 5px; border-bottom: 1px solid #e5e7eb; }
    .r { text-align: right; }
    tfoot td { font-weight: bold; border-top: 2px solid #1e3a5f; }
    .foot { margin-top: 12px; color: #6b7280; font-size: 8px; }
</style>
</head>
<body>
<h1>{{ $title }}</h1>
<div class="company">{{ $company->legal_name }}@if($company->ruc) · RUC {{ $company->ruc }}@endif</div>
@foreach($meta as [$label, $value])
    <div class="meta"><strong>{{ $label }}:</strong> {{ $value }}</div>
@endforeach
<table>
    <thead><tr>
        @foreach($columns as $key => $label)<th class="{{ in_array($key, $moneyKeys) ? 'r' : '' }}">{{ $label }}</th>@endforeach
    </tr></thead>
    <tbody>
    @forelse($rows as $row)
        <tr>@foreach($columns as $key => $label)
            <td class="{{ in_array($key, $moneyKeys) ? 'r' : '' }}">{{ in_array($key, $moneyKeys) && is_numeric($row[$key] ?? null) ? 'S/ '.number_format((float) $row[$key], 2) : (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($row[$key] ?? '')) ? date('d/m/Y', strtotime($row[$key])) : ($row[$key] ?? '')) }}</td>
        @endforeach</tr>
    @empty
        <tr><td colspan="{{ count($columns) }}" style="text-align:center;color:#6b7280">Sin resultados</td></tr>
    @endforelse
    </tbody>
    @if($totals && count($rows))
    <tfoot><tr>
        @foreach($columns as $key => $label)
            <td class="{{ in_array($key, $moneyKeys) ? 'r' : '' }}">@if(array_key_exists($key, $totals)){{ 'S/ '.number_format((float) $totals[$key], 2) }}@elseif($loop->first)Total @endif</td>
        @endforeach
    </tr></tfoot>
    @endif
</table>
<div class="foot">Generado el {{ $generatedAt }}. Documento informativo; no es un comprobante de pago.</div>
</body>
</html>
