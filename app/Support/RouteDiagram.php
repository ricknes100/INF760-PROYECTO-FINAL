<?php

namespace App\Support;

/**
 * Esquema de un recorrido como SVG propio (sin Mapbox ni imágenes remotas):
 * trazo guardado + paradas numeradas, ajustado a un recuadro con la proporción correcta.
 */
class RouteDiagram
{
    public const WIDTH = 520;
    public const HEIGHT = 260;
    public const MARGIN = 26;
    public const MAX_POINTS = 150;

    /**
     * @param  array<int, array{lat: float|int|string, lng: float|int|string}>  $path
     * @param  array<int, array{latitude: float|int|string, longitude: float|int|string, order?: int, type?: string}>  $stops
     * @return string|null SVG, o null si no hay trazo ni paradas con coordenadas
     */
    public static function svg(array $path, array $stops, string $color = '0ea5e9'): ?string
    {
        $line = [];
        foreach ($path as $p) {
            if (isset($p['lat'], $p['lng']) && is_numeric($p['lat']) && is_numeric($p['lng'])) {
                $line[] = [(float) $p['lng'], (float) $p['lat']];
            }
        }

        $marks = [];
        foreach (array_values($stops) as $i => $s) {
            if (isset($s['latitude'], $s['longitude']) && is_numeric($s['latitude']) && is_numeric($s['longitude'])) {
                $marks[] = [(float) $s['longitude'], (float) $s['latitude'], (int) ($s['order'] ?? $i + 1), (string) ($s['type'] ?? 'intermedio')];
            }
        }

        if ($line === [] && $marks === []) {
            return null;
        }

        // Proyección plana: la longitud se escala con cos(latitud media) para no deformar.
        $all = array_merge($line, array_map(fn ($m) => [$m[0], $m[1]], $marks));
        $latMid = array_sum(array_column($all, 1)) / count($all);
        $k = cos(deg2rad($latMid));

        $project = fn (array $p) => [$p[0] * $k, $p[1]];
        $pts = array_map($project, $all);
        $minX = min(array_column($pts, 0));
        $maxX = max(array_column($pts, 0));
        $minY = min(array_column($pts, 1));
        $maxY = max(array_column($pts, 1));

        $dx = $maxX - $minX;
        $dy = $maxY - $minY;
        $availW = self::WIDTH - 2 * self::MARGIN;
        $availH = self::HEIGHT - 2 * self::MARGIN;
        $scale = ($dx <= 0 && $dy <= 0) ? 1.0 : min($dx > 0 ? $availW / $dx : INF, $dy > 0 ? $availH / $dy : INF);
        $offX = self::MARGIN + ($availW - $dx * $scale) / 2;
        $offY = self::MARGIN + ($availH - $dy * $scale) / 2;

        $toPx = function (array $p) use ($project, $minX, $maxY, $scale, $offX, $offY) {
            [$x, $y] = $project($p);

            return [$offX + ($x - $minX) * $scale, $offY + ($maxY - $y) * $scale];
        };

        $color = '#'.self::safeColor($color);
        $out = [];
        $out[] = '<svg xmlns="http://www.w3.org/2000/svg" width="'.self::WIDTH.'" height="'.self::HEIGHT.'" viewBox="0 0 '.self::WIDTH.' '.self::HEIGHT.'">';
        $out[] = '<rect x="0.5" y="0.5" width="'.(self::WIDTH - 1).'" height="'.(self::HEIGHT - 1).'" fill="#f8fafc" stroke="#cbd5e1"/>';

        if (count($line) >= 2) {
            $px = array_map($toPx, self::simplify($line, self::MAX_POINTS));
            $points = implode(' ', array_map(fn ($p) => round($p[0], 1).','.round($p[1], 1), $px));
            $out[] = '<polyline points="'.$points.'" fill="none" stroke="'.$color.'" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>';
        }

        $last = count($marks) - 1;
        foreach ($marks as $i => [$lng, $lat, $order, $type]) {
            [$x, $y] = $toPx([$lng, $lat]);
            $fill = $type === 'origen' ? '#16a34a' : ($type === 'destino' ? '#dc2626' : '#475569');
            $out[] = '<circle cx="'.round($x, 1).'" cy="'.round($y, 1).'" r="8" fill="'.$fill.'" stroke="#ffffff" stroke-width="1.5"/>';
            $out[] = '<text x="'.round($x, 1).'" y="'.round($y + 3, 1).'" font-size="9" font-family="DejaVu Sans, sans-serif" font-weight="bold" fill="#ffffff" text-anchor="middle">'.$order.'</text>';
        }

        $out[] = '</svg>';

        return implode('', $out);
    }

    public static function dataUri(array $path, array $stops, string $color = '0ea5e9'): ?string
    {
        $svg = self::svg($path, $stops, $color);

        return $svg === null ? null : 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /**
     * Douglas–Peucker con tolerancia creciente hasta quedar en $max puntos o menos.
     *
     * @param  array<int, array{0: float, 1: float}>  $points
     * @return array<int, array{0: float, 1: float}>
     */
    public static function simplify(array $points, int $max = self::MAX_POINTS): array
    {
        $points = array_values($points);
        if (count($points) <= $max || count($points) < 3) {
            return $points;
        }

        $xs = array_column($points, 0);
        $ys = array_column($points, 1);
        $diag = hypot(max($xs) - min($xs), max($ys) - min($ys));
        $eps = max($diag, 1e-9) * 0.0002;

        do {
            $result = self::douglasPeucker($points, $eps);
            $eps *= 1.6;
        } while (count($result) > $max);

        return $result;
    }

    private static function douglasPeucker(array $points, float $eps): array
    {
        $n = count($points);
        $keep = array_fill(0, $n, false);
        $keep[0] = $keep[$n - 1] = true;
        $stack = [[0, $n - 1]];

        while ($stack) {
            [$a, $b] = array_pop($stack);
            $maxD = 0.0;
            $idx = -1;
            for ($i = $a + 1; $i < $b; $i++) {
                $d = self::distance($points[$i], $points[$a], $points[$b]);
                if ($d > $maxD) {
                    $maxD = $d;
                    $idx = $i;
                }
            }
            if ($idx !== -1 && $maxD > $eps) {
                $keep[$idx] = true;
                $stack[] = [$a, $idx];
                $stack[] = [$idx, $b];
            }
        }

        $out = [];
        foreach ($points as $i => $p) {
            if ($keep[$i]) {
                $out[] = $p;
            }
        }

        return $out;
    }

    /** Distancia de $p al segmento a–b. */
    private static function distance(array $p, array $a, array $b): float
    {
        $dx = $b[0] - $a[0];
        $dy = $b[1] - $a[1];
        $len2 = $dx * $dx + $dy * $dy;
        if ($len2 == 0.0) {
            return hypot($p[0] - $a[0], $p[1] - $a[1]);
        }
        $t = max(0, min(1, (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $len2));

        return hypot($p[0] - ($a[0] + $t * $dx), $p[1] - ($a[1] + $t * $dy));
    }

    /** Solo un color hexadecimal de 3 a 6 dígitos (se incrusta en el SVG). */
    public static function safeColor(string $color): string
    {
        $color = ltrim($color, '#');

        return preg_match('/^[0-9a-fA-F]{3,6}$/', $color) ? $color : '0ea5e9';
    }
}
