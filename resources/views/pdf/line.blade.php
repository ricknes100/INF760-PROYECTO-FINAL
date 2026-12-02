<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Reporte de línea {{ $line['label'] }}</title>
@php
    $hex = '#'.$line['color'];
    $ink = \App\Support\ColorContrast::textOn($line['color']);
    $types = ['origen' => 'Origen', 'intermedio' => 'Intermedia', 'destino' => 'Destino'];
    $labels = ['ida' => 'Ida', 'vuelta' => 'Vuelta'];
    foreach ($line['identifiers'] as $d => $id) {
        $labels[$d] .= ' · '.$id;
    }
@endphp
<style>
    @page { margin: 24px 28px 48px 28px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
    h1 { font-size: 15px; margin: 0; }
    h2 { font-size: 12px; margin: 14px 0 4px; }
    .head { width: 100%; border-bottom: 2px solid #111; margin-bottom: 10px; padding-bottom: 6px; }
    .head td { vertical-align: top; }
    .meta { text-align: right; color: #444; font-size: 9px; }
    .muted { color: #666; }
    table.kv { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    table.kv td { padding: 3px 6px; border-bottom: 1px solid #ddd; }
    table.kv td.k { width: 22%; color: #555; }
    table.cartel { width: 100%; border-collapse: collapse; border: 2px solid {{ $hex }}; margin: 6px 0 10px; }
    table.cartel td { vertical-align: top; padding: 8px; }
    td.badge { width: 24%; background: {{ $hex }}; color: {{ $ink }}; text-align: center; }
    .big { font-size: 34px; font-weight: bold; }
    table.t { width: 100%; border-collapse: collapse; }
    table.t th { background: #eee; text-align: left; padding: 3px 4px; border-bottom: 1px solid #999; }
    table.t td { padding: 3px 4px; border-bottom: 1px solid #ddd; }
    .tag { font-size: 8px; padding: 1px 4px; color: #fff; }
    .org { background: #16a34a; } .dst { background: #dc2626; }
    .dir { page-break-inside: avoid; }
    .diagram { text-align: center; margin: 6px 0 2px; }
    .cap { text-align: center; font-size: 8px; color: #666; margin-bottom: 6px; }
    .footer { position: fixed; bottom: -30px; left: 0; right: 0; font-size: 8px; color: #555; border-top: 1px solid #bbb; padding-top: 3px; }
    .pagenum:before { content: counter(page); }
</style>
</head>
<body>
<div class="footer">
    <table style="width:100%"><tr>
        <td>{{ $union }} · {{ $city }} · Generado el {{ $generatedAt }} por {{ $generatedBy }}</td>
        <td style="text-align:right">Página <span class="pagenum"></span></td>
    </tr></table>
</div>

<table class="head">
    <tr>
        <td style="width:63px"><img src="{{ \App\Support\PdfAssets::logo() }}" width="55" height="55" alt="Sindicato 16 de Noviembre"></td>
        <td>
            <h1>{{ $union }}</h1>
            <div class="muted">{{ $city }}</div>
        </td>
        <td class="meta">Generado: {{ $generatedAt }}<br>Por: {{ $generatedBy }}</td>
    </tr>
</table>

<h1>Reporte de línea {{ $line['label'] }}</h1>
<table class="kv" style="margin-top:6px">
    <tr><td class="k">Estado</td><td>{{ $line['active'] ? 'Activa' : 'Inactiva' }}</td>
        <td class="k">Color</td><td>#{{ $line['color'] }}</td></tr>
    <tr><td class="k">Asignados hoy</td><td colspan="3">{{ $assigned }}</td></tr>
</table>

<h2>Cartel</h2>
<table class="cartel">
    <tr>
        <td class="badge">
            <div class="big" @if(mb_strlen($line['label']) > 4) style="font-size:18px" @endif>{{ $line['label'] }}</div>
            <div>Línea {{ $line['label'] }}</div>
            <div>{{ $line['active'] ? 'Activa' : 'Inactiva' }}</div>
        </td>
        @foreach(['ida', 'vuelta'] as $key)
            <td style="width:38%">
                <strong>{{ $labels[$key] }}</strong>
                @php($dir = $directions[$key])
                @if($dir && count($dir['sign']))
                    <table style="width:100%;border-collapse:collapse;margin-top:3px">
                    @foreach($dir['sign'] as $s)
                        <tr>
                            <td style="width:18px;color:#666">{{ $s['order'] }}.</td>
                            <td>{{ $s['name'] }}
                                @if($s['type'] === 'origen')<span class="tag org">Origen</span>@endif
                                @if($s['type'] === 'destino')<span class="tag dst">Destino</span>@endif
                            </td>
                        </tr>
                    @endforeach
                    </table>
                @else
                    <div class="muted" style="margin-top:3px">Sin cartel definido</div>
                @endif
            </td>
        @endforeach
    </tr>
</table>

@foreach(['ida', 'vuelta'] as $key)
    @php($dir = $directions[$key])
    <div class="dir">
        <h2>{{ $labels[$key] }}</h2>
        @if(! $dir)
            <p class="muted">Esta línea todavía no tiene el sentido de {{ $key }}.</p>
        @else
            <table class="kv">
                <tr><td class="k">Origen</td><td>{{ $dir['origin'] ?? '—' }}</td>
                    <td class="k">Destino</td><td>{{ $dir['destination'] ?? '—' }}</td></tr>
                <tr><td class="k">Distancia</td><td>{{ number_format($dir['distance_km'], 2, '.', '') }} km</td>
                    <td class="k">Paradas</td><td>{{ count($dir['stops']) }}</td></tr>
            </table>

            @if($dir['diagram'] ?? null)
                <div class="diagram"><img src="{{ $dir['diagram'] }}" width="468" alt="Esquema del recorrido"></div>
                <div class="cap">Esquema del recorrido (sin fondo de mapa)</div>
            @else
                <p class="muted">Sin trazo ni paradas para dibujar el esquema.</p>
            @endif

            @if(count($dir['stops']))
                <table class="t">
                    <thead><tr><th>Orden</th><th>Parada</th><th>Tipo</th><th>Latitud</th><th>Longitud</th><th>Cartel</th></tr></thead>
                    <tbody>
                    @foreach($dir['stops'] as $s)
                        <tr>
                            <td>{{ $s['order'] }}</td>
                            <td>{{ $s['name'] }}</td>
                            <td>{{ $types[$s['type']] ?? $s['type'] }}</td>
                            <td>{{ number_format($s['latitude'], 7, '.', '') }}</td>
                            <td>{{ number_format($s['longitude'], 7, '.', '') }}</td>
                            <td>{{ $s['on_sign'] ? 'Sí' : '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @else
                <p class="muted">Sin paradas registradas.</p>
            @endif
        @endif
    </div>
@endforeach
</body>
</html>
