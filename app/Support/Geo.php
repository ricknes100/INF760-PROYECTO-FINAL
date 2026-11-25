<?php

namespace App\Support;

class Geo
{
    private const EARTH_RADIUS_KM = 6371.0088;

    /**
     * Distancia total (km) de una polilínea [['lat' => .., 'lng' => ..], ...]
     * usando la fórmula de Haversine. Se calcula en el servidor para no
     * confiar en un valor enviado por el cliente.
     */
    public static function distanceKm(array $points): float
    {
        $total = 0.0;

        for ($i = 1; $i < count($points); $i++) {
            $total += self::haversine($points[$i - 1], $points[$i]);
        }

        return round($total, 2);
    }

    private static function haversine(array $a, array $b): float
    {
        $lat1 = deg2rad((float) $a['lat']);
        $lat2 = deg2rad((float) $b['lat']);
        $dLat = $lat2 - $lat1;
        $dLng = deg2rad((float) $b['lng'] - (float) $a['lng']);

        $h = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1, sqrt($h)));
    }
}
