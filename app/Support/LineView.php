<?php

namespace App\Support;

use App\Models\Line;
use Illuminate\Support\Collection;

/** Estructura de una línea (ida + vuelta) para las pantallas y DirectionPanel. */
class LineView
{
    /**
     * @param  Collection<int, Line>  $rows  filas de una misma línea, con route.stops ordenadas
     * @return array{ida: ?array, vuelta: ?array}
     */
    public static function directions(Collection $rows): array
    {
        $byDirection = $rows->keyBy('direction');

        return [
            'ida' => isset($byDirection['ida']) ? self::direction($byDirection['ida']) : null,
            'vuelta' => isset($byDirection['vuelta']) ? self::direction($byDirection['vuelta']) : null,
        ];
    }

    public static function direction(Line $line): array
    {
        $route = $line->route;
        $stops = $route?->stops ?? collect();   // ya vienen en orden

        return [
            'id'          => $line->id,
            'distance_km' => (float) ($route?->distance_km ?? 0),
            'path'        => $route?->path ?? [],
            'origin'      => $stops->first()?->name,
            'destination' => $stops->count() > 1 ? $stops->last()->name : null,
            'stops'       => $stops->map(fn ($s) => [
                'id'        => $s->id,
                'name'      => $s->name,
                'latitude'  => (float) $s->latitude,
                'longitude' => (float) $s->longitude,
                'order'     => (int) $s->pivot->stop_order,
                'type'      => $s->pivot->stop_type,
                'on_sign'   => (bool) $s->pivot->on_sign,
            ])->values()->all(),
        ];
    }

    /** Filas de las líneas con ese nombre, con ruta y paradas en orden (una sola consulta + eager). */
    public static function rowsByName(array|Collection $names): Collection
    {
        return Line::whereIn('name', $names)
            ->with(['route.stops' => fn ($q) => $q->orderBy('route_stop.stop_order')])
            ->get()
            ->groupBy('name');
    }
}
