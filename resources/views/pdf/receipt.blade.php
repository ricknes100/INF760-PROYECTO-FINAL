<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Recibo {{ $r['number'] }}</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
    h1 { font-size: 14px; margin: 0; }
    .head { width: 100%; border-bottom: 2px solid #111; margin-bottom: 10px; padding-bottom: 6px; }
    .head td { vertical-align: top; }
    .num { text-align: right; font-size: 13px; font-weight: bold; }
    table.rows { width: 100%; border-collapse: collapse; }
    table.rows td { padding: 4px 6px; border-bottom: 1px solid #ddd; }
    table.rows td.k { width: 28%; color: #555; }
    .amount { font-size: 15px; font-weight: bold; }
    .sign { width: 100%; margin-top: 40px; }
    .sign td { width: 50%; text-align: center; padding: 0 20px; }
    .line { border-top: 1px solid #111; padding-top: 3px; }
</style>
</head>
<body>
<table class="head">
    <tr>
        <td style="width:63px"><img src="{{ \App\Support\PdfAssets::logo() }}" width="55" height="55" alt="Sindicato 16 de Noviembre"></td>
        <td>
            <h1>{{ $r['union'] }}</h1>
            <div style="color:#555">{{ $r['city'] }}</div>
        </td>
        <td class="num">RECIBO N° {{ $r['number'] }}<br><span style="font-weight:normal;font-size:11px">Fecha: {{ $r['date'] }}</span></td>
    </tr>
</table>

<table class="rows">
    <tr><td class="k">Recibí de</td><td>{{ $r['member_name'] }} (CI {{ $r['member_ci'] }})</td></tr>
    <tr><td class="k">Concepto</td><td>{{ $r['concept'] }}@if($r['description']) — {{ $r['description'] }}@endif</td></tr>
    <tr><td class="k">Monto</td><td><span class="amount">Bs {{ $r['amount'] }}</span></td></tr>
    <tr><td class="k">Son</td><td>{{ $r['amount_words'] }}</td></tr>
    <tr><td class="k">Método de pago</td><td>{{ $r['method'] }}@if($r['reference']) — Comprobante N° {{ $r['reference'] }}@endif</td></tr>
    @if($r['observation'])<tr><td class="k">Observación</td><td>{{ $r['observation'] }}</td></tr>@endif
    <tr><td class="k">Saldo pendiente</td><td>Bs {{ $r['balance_after'] }}</td></tr>
    <tr><td class="k">Registrado por</td><td>{{ $r['registered_by'] ?? '—' }}</td></tr>
</table>

<table class="sign">
    <tr>
        <td><div class="line">Firma del afiliado</div></td>
        <td><div class="line">Firma y sello del sindicato</div></td>
    </tr>
</table>
</body>
</html>
