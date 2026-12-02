<?php

namespace App\Support;

use App\Models\Line;
use App\Models\Route;

/**
 * Escritura de una dirección (ida o vuelta) de una línea: ruta, trazo, distancia y paradas.
 * La distancia siempre se calcula en el servidor desde el trazo guardado.
 */
class LineBuilder
{
    /**
     * Guarda trazo y paradas de la ruta de $line.
     *
     * @param  array<int, array{lat: float|int|string, lng: float|int|string}>  $path
     * @param  array<int, array{id: int, inBanner?: bool}>  $stops  en el orden definitivo
     */
    public static function saveDirection(Line $line, array $path, array $stops): Route
    {
        $path = self::cleanPath($path);

        $route = $line->route ?? $line->route()->make(['available' => true]);
        $route->fill(['path' => $path, 'distance_km' => Geo::distanceKm($path)])->save();

        $route->stops()->sync(self::pivotData($stops));

        return $route;
    }

    /** Solo lat/lng numéricos, sin datos extra del cliente. */
    public static function cleanPath(array $path): array
    {
        return array_values(array_map(
            fn ($p) => ['lat' => (float) $p['lat'], 'lng' => (float) $p['lng']],
            $path
        ));
    }

    /**
     * Datos del pivote route_stop: el orden es el del arreglo recibido;
     * la primera es origen, la última destino; inBanner marca las del cartel.
     */
    public static function pivotData(array $stops): array
    {
        $stops = array_values($stops);
        $last = count($stops) - 1;
        $pivot = [];

        foreach ($stops as $i => $stop) {
            $pivot[$stop['id']] = [
                'stop_type' => match (true) {
                    $i === 0 => 'origen',
                    $i === $last => 'destino',
                    default => 'intermedio',
                },
                'stop_order' => $i + 1,
                'on_sign' => filter_var($stop['inBanner'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return $pivot;
    }

    /** Paradas de una ruta como [{id, inBanner}] en orden. */
    public static function orderedStops(Route $route): array
    {
        return $route->stops()->orderBy('route_stop.stop_order')->get()
            ->map(fn ($s) => ['id' => $s->id, 'inBanner' => (bool) $s->pivot->on_sign])
            ->all();
    }

    /** Trazo provisional uniendo las paradas en orden (para rutas sin trazo). */
    public static function pathFromStops(Route $route): array
    {
        return $route->stops()->orderBy('route_stop.stop_order')->get()
            ->map(fn ($s) => ['lat' => (float) $s->latitude, 'lng' => (float) $s->longitude])
            ->all();
    }

    /** Crea la fila contraria como copia invertida de $line (trazo y paradas al revés). */
    public static function createReversedPartner(Line $line): Line
    {
        $direction = $line->direction === 'ida' ? 'vuelta' : 'ida';
        $partner = Line::create([
            'name' => $line->name,
            'direction' => $direction,
            'color' => $line->color,
            'active' => $line->active,
        ]);

        $route = $line->route;
        $path = array_reverse($route?->path ?? []);
        $stops = array_reverse($route ? self::orderedStops($route) : []);

        $new = $partner->route()->create([
            'available' => $route?->available ?? true,
            'distance_km' => $route?->distance_km ?? 0,
            'path' => $path ?: null,
        ]);
        $new->stops()->sync(self::pivotData($stops));

        LinePairing::link($line, $partner);

        return $partner;
    }
}
