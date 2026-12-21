<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $title }} {{ $number }}</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #172033; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .company { font-size: 15px; font-weight: bold; color: #172b4d; }
    .muted { color: #64748b; }
    .box { border: 2px solid #172b4d; border-radius: 6px; padding: 10px; text-align: center; }
    .box .t { font-size: 13px; font-weight: bold; text-transform: uppercase; }
    .box .n { font-size: 15px; color: #2563eb; margin-top: 4px; }
    .info { margin: 16px 0; }
    .info td { padding: 2px 4px; }
    .info .k { width: 110px; color: #64748b; }
    .items th { background: #172b4d; color: #fff; text-align: left; padding: 6px; font-size: 9px; }
    .items td { padding: 5px 6px; border-bottom: 1px solid #e2e8f0; }
    .items .r { text-align: right; }
    .total { margin-top: 10px; text-align: right; font-size: 14px; font-weight: bold; }
    .annulled { color: #dc2626; font-size: 22px; font-weight: bold; text-align: center; border: 3px solid #dc2626; padding: 6px; margin: 10px 0; }
    .sign { margin-top: 60px; width: 200px; border-top: 1px solid #172033; text-align: center; padding-top: 4px; }
    .foot { margin-top: 24px; color: #64748b; font-size: 8px; text-align: center; }
</style>
</head>
<body>
<table class="head"><tr>
    <td>
        <div class="company">{{ $company->legal_name }}</div>
        @if($company->ruc)<div>RUC {{ $company->ruc }}</div>@endif
        <div class="muted">{{ $company->fiscal_address }}</div>
        <div class="muted">{{ $company->phone }} {{ $company->email }}</div>
    </td>
    <td style="width:200px"><div class="box"><div class="t">{{ $title }}</div><div class="n">{{ $number }}</div></div></td>
</tr></table>
@if($annulled)<div class="annulled">ANULADO</div>@endif
<table class="info">
    @foreach($info as $label => $value)
        @if($value)<tr><td class="k">{{ $label }}</td><td>{{ $value }}</td></tr>@endif
    @endforeach
</table>
<table class="items">
    <thead><tr>@foreach($columns as $c)<th class="{{ $loop->index >= count($columns) - 3 ? 'r' : '' }}">{{ $c }}</th>@endforeach</tr></thead>
    <tbody>
        @foreach($rows as $row)
            <tr>@foreach($row as $cell)<td class="{{ $loop->index >= count($columns) - 3 ? 'r' : '' }}">{{ $cell }}</td>@endforeach</tr>
        @endforeach
    </tbody>
</table>
<div class="total">Total: {{ $total }}</div>
@if($schedule)
    <p><strong>Cronograma de cuotas</strong></p>
    <table class="items">
        <thead><tr><th>Cuota</th><th>Vencimiento</th><th class="r">Importe</th><th class="r">Pendiente</th></tr></thead>
        <tbody>@foreach($schedule as $s)<tr><td>{{ $s[0] }}</td><td>{{ $s[1] }}</td><td class="r">{{ $s[2] }}</td><td class="r">{{ $s[3] }}</td></tr>@endforeach</tbody>
    </table>
@endif
@if($notes)<p class="muted">Observaciones: {{ $notes }}</p>@endif
<div class="sign">Firma de conformidad</div>
<div class="foot">Documento interno de control. No es un comprobante de pago.</div>
</body>
</html>
