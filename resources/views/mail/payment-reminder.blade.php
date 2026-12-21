<!DOCTYPE html>
<html lang="es">
<body style="font-family: Arial, sans-serif; color:#1f2937; font-size:14px;">
<p>Estimado(a) {{ $customerName }}:</p>
<p>Le recordamos que tiene las siguientes cuotas pendientes con <strong>{{ $companyName }}</strong>:</p>
<table cellpadding="6" cellspacing="0" style="border-collapse:collapse; width:100%; max-width:560px;">
    <tr style="background:#1e3a5f; color:#fff; text-align:left;"><th>Venta</th><th>Cuota</th><th>Vence</th><th style="text-align:right">Saldo</th></tr>
    @foreach($installments as $i)
    <tr style="border-bottom:1px solid #e5e7eb;">
        <td>{{ $i['sale'] }}</td><td>{{ $i['number'] }}</td>
        <td>{{ \Carbon\Carbon::parse($i['due_date'])->format('d/m/Y') }}@if($i['overdue']) <strong style="color:#b91c1c">(vencida)</strong>@endif</td>
        <td style="text-align:right">S/ {{ number_format((float) $i['pending'], 2) }}</td>
    </tr>
    @endforeach
    <tr><td colspan="3" style="text-align:right"><strong>Total pendiente</strong></td><td style="text-align:right"><strong>S/ {{ number_format((float) $total, 2) }}</strong></td></tr>
</table>
<p>Si ya realizó el pago, por favor ignore este mensaje. Para cualquier consulta, comuníquese con nosotros.</p>
<p>Atentamente,<br>{{ $companyName }}</p>
</body>
</html>
