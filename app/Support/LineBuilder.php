<?php

namespace App\Support;

use App\Models\Line;
use App\Models\Route;
use Illuminate\Support\Facades\DB;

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
     * @param  array<int, array{order: int, segment_id: int, reversed: bool}>  $segments  vínculos con tramos
     */
    public static function saveDirection(Line $line, array $path, array $stops, array $segments = []): Route
    {
        $path = self::cleanPath($path);

        $route = $line->route ?? $line->route()->make(['available' => true]);
        $route->fill(['path' => $path, 'distance_km' => Geo::distanceKm($path)])->save();

        $route->stops()->sync(self::pivotData($stops));
        self::saveSegments($route, $segments);

        return $route;
    }

    /** Reemplaza los vínculos de la ruta con los tramos (un mismo tramo podría repetirse: no sirve sync). */
    public static function saveSegments(Route $route, array $segments): void
    {
        DB::table('route_segment')->where('route_id', $route->id)->delete();
        DB::table('route_segment')->insert(array_map(fn ($link) => [
            'route_id'   => $route->id,
            'segment_id' => (int) $link['segment_id'],
            'order'      => (int) $link['order'],
            'reversed'   => filter_var($link['reversed'], FILTER_VALIDATE_BOOLEAN),
            'created_at' => now(),
            'updated_at' => now(),
        ], array_values($segments)));
    }

    /** Vínculos de una ruta como [{order, segment_id, reversed}]. */
    public static function segmentLinks(Route $route): array
    {
        return $route->segments->map(fn ($s) => [
            'order'      => (int) $s->pivot->order,
            'segment_id' => $s->id,
            'reversed'   => (bool) $s->pivot->reversed,
        ])->values()->all();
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

        // Los tramos van en sentido contrario: se numeran desde el otro extremo.
        $count = count($stops) - 1;
        self::saveSegments($new, array_map(fn ($link) => [
            'order'      => $count - $link['order'] + 1,
            'segment_id' => $link['segment_id'],
            'reversed'   => ! $link['reversed'],
        ], $route ? self::segmentLinks($route) : []));

        LinePairing::link($line, $partner);

        return $partner;
    }
}
