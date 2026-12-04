<?php

namespace App\Support;

/**
 * Regla "el trazo pasa por todas las paradas, en orden".
 *
 * MISMO ALGORITMO que resources/js/Composables/useRouteCoverage.js: si cambias uno, cambia el otro.
 *
 * Se trabaja en metros con una proyección local equirectangular (lat0 = primer punto del trazo).
 * El cursor es una posición sobre el trazo (segmento + fracción t): cada parada se busca desde ahí,
 * en el PRIMER segmento a <= tolerancia. Un problema no mueve el cursor (sin errores en cascada).
 */
class RouteCoverage
{
    /** Única fuente de la tolerancia; llega al frontend como prop `routeToleranceM`. */
    public const TOLERANCE_M = 30;

    /**
     * @param  array<int, array{lat: float|int|string, lng: float|int|string}>  $path
     * @param  array<int, array{id: int, name: string, latitude: mixed, longitude: mixed}>  $stops  en orden
     * @return array<int, array{stop_id: int, name: string, kind: 'lejos'|'orden', distance_m: ?int}>
     */
    public static function check(array $path, array $stops, float $toleranceM = self::TOLERANCE_M): array
    {
        $path = array_values($path);
        $lat0 = (float) ($path[0]['lat'] ?? 0);
        $project = fn ($lat, $lng) => [(float) $lng * cos(deg2rad($lat0)) * 111320, (float) $lat * 110540];

        $points = array_map(fn ($p) => $project($p['lat'], $p['lng']), $path);
        $segments = count($points) - 1;
        $problems = [];
        $cursor = 0;
        $cursorT = 0.0;

        foreach ($stops as $stop) {
            $p = $project($stop['latitude'], $stop['longitude']);
            $found = false;

            for ($i = $cursor; $i < $segments; $i++) {
                [$distance, $t] = self::toSegment($p, $points[$i], $points[$i + 1], $i === $cursor ? $cursorT : 0.0);

                if ($distance <= $toleranceM) {
                    [$cursor, $cursorT, $found] = [$i, $t, true];
                    break;
                }
            }

            if ($found) {
                continue;
            }

            $min = null;
            for ($i = 0; $i < $segments; $i++) {
                $distance = self::toSegment($p, $points[$i], $points[$i + 1])[0];
                $min = $min === null ? $distance : min($min, $distance);
            }

            // Pasa por la parada, pero solo antes de la posición ya recorrida: está fuera de orden.
            $problems[] = [
                'stop_id' => (int) $stop['id'],
                'name' => (string) $stop['name'],
                'kind' => $min !== null && $min <= $toleranceM ? 'orden' : 'lejos',
                'distance_m' => $min === null ? null : (int) round($min),
            ];
        }

        return $problems;
    }

    /** Distancia de p al tramo del segmento ab comprendido entre las fracciones $from y 1. @return array{float, float} */
    private static function toSegment(array $p, array $a, array $b, float $from = 0.0): array
    {
        $dx = $b[0] - $a[0];
        $dy = $b[1] - $a[1];
        $length = $dx * $dx + $dy * $dy;
        $t = $length > 0 ? (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $length : 0.0;
        $t = max($from, min(1.0, $t));

        return [hypot($p[0] - $a[0] - $t * $dx, $p[1] - $a[1] - $t * $dy), $t];
    }
}
