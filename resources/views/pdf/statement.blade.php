<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Estado de cuenta</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
    h1 { font-size: 14px; margin: 0; }
    h2 { font-size: 12px; margin: 16px 0 4px; }
    table.t { width: 100%; border-collapse: collapse; }
    table.t th { background: #eee; text-align: left; padding: 4px; border-bottom: 1px solid #999; }
    table.t td { padding: 4px; border-bottom: 1px solid #ddd; }
    .r { text-align: right; }
    .tot td { font-weight: bold; border-top: 2px solid #111; }
</style>
</head>
<body>
<table style="border-collapse:collapse">
    <tr>
        <td style="width:63px"><img src="{{ \App\Support\PdfAssets::logo() }}" width="55" height="55" alt="Sindicato 16 de Noviembre"></td>
        <td style="vertical-align:middle">
            <h1>{{ $union }}</h1>
            <div>{{ $city }}</div>
        </td>
    </tr>
</table>
<div>Estado de cuenta al {{ $today }}</div>
<p><strong>{{ $s['member']['name'] }}</strong> · CI {{ $s['member']['ci'] }}@if($s['member']['license']) · Licencia {{ $s['member']['license'] }}@endif</p>

<h2>Cobros</h2>
<table class="t">
    <thead><tr><th>Concepto</th><th class="r">Monto (Bs)</th><th class="r">Pagado (Bs)</th><th class="r">Saldo (Bs)</th><th>Estado</th></tr></thead>
    <tbody>
    @forelse($s['items'] as $i)
        <tr>
            <td>{{ $i['concept'] }}</td>
            <td class="r">{{ number_format($i['amount'], 2, '.', '') }}</td>
            <td class="r">{{ number_format($i['paid'], 2, '.', '') }}</td>
            <td class="r">{{ number_format($i['balance'], 2, '.', '') }}</td>
            <td>{{ ucfirst($i['status']) }}</td>
        </tr>
    @empty
        <tr><td colspan="5">Sin cobros registrados.</td></tr>
    @endforelse
        <tr class="tot">
            <td>Totales</td>
            <td class="r">{{ number_format($s['totals']['charged'], 2, '.', '') }}</td>
            <td class="r">{{ number_format($s['totals']['paid'], 2, '.', '') }}</td>
            <td class="r">{{ number_format($s['totals']['balance'], 2, '.', '') }}</td>
            <td></td>
        </tr>
    </tbody>
</table>

<h2>Recibos emitidos</h2>
<table class="t">
    <thead><tr><th>Recibo</th><th>Fecha</th><th>Concepto</th><th>Método</th><th class="r">Monto (Bs)</th></tr></thead>
    <tbody>
    @forelse($s['receipts'] as $x)
        <tr>
            <td>{{ $x['receipt_number'] }}</td>
            <td>{{ \Illuminate\Support\Carbon::parse($x['date'])->format('d/m/Y') }}</td>
            <td>{{ $x['concept'] }}</td>
            <td>{{ ucfirst($x['method']) }}@if($x['reference']) ({{ $x['reference'] }})@endif</td>
            <td class="r">{{ number_format($x['amount'], 2, '.', '') }}</td>
        </tr>
    @empty
        <tr><td colspan="5">Sin recibos emitidos.</td></tr>
    @endforelse
    </tbody>
</table>
</body>
</html>
