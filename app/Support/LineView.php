<?php

namespace App\Support;

use App\Models\Line;
use Illuminate\Support\Collection;

/** Estructura de una línea (ida + vuelta, unidas por pair_id) para las pantallas y DirectionPanel. */
class LineView
{
    /** Relaciones a cargar en la fila representante: su ruta y la de su pareja, con paradas en orden. */
    public static function relations(): array
    {
        $ordered = fn ($q) => $q->orderBy('route_stop.stop_order');

        return ['route.stops' => $ordered, 'pair.route.stops' => $ordered, 'route.segments', 'pair.route.segments'];
    }

    /** Fila representante (la ida) de cualquier fila de una línea, con todo lo necesario cargado. */
    public static function load(Line $line): Line
    {
        $rep = $line->isVuelta() && $line->pair_id ? Line::findOrFail($line->pair_id) : $line;

        return $rep->load(self::relations());
    }

    /** Las dos filas de la línea (la representante y su pareja), ya cargadas. */
    public static function rows(Line $rep): Collection
    {
        return collect([$rep, $rep->pair])->filter()->values();
    }

    /** ¿Alguna de las dos filas está activa? */
    public static function active(Line $rep): bool
    {
        return self::rows($rep)->contains(fn (Line $r) => $r->active);
    }

    /**
     * @return array{ida: ?array, vuelta: ?array}
     */
    public static function directions(Line $rep): array
    {
        $byDirection = self::rows($rep)->keyBy('direction');

        return [
            'ida' => isset($byDirection['ida']) ? self::direction($byDirection['ida']) : null,
            'vuelta' => isset($byDirection['vuelta']) ? self::direction($byDirection['vuelta']) : null,
        ];
    }

    public static function direction(Line $line): array
    {
        $route = $line->route;
        $stops = $route?->stops ?? collect();   // ya vienen en orden

        $mapped = $stops->map(fn ($s) => [
            'id'        => $s->id,
            'name'      => $s->name,
            'latitude'  => (float) $s->latitude,
            'longitude' => (float) $s->longitude,
            'order'     => (int) $s->pivot->stop_order,
            'type'      => $s->pivot->stop_type,
            'on_sign'   => (bool) $s->pivot->on_sign,
        ])->values();

        return [
            'id'          => $line->id,
            'distance_km' => (float) ($route?->distance_km ?? 0),
            'path'        => $route?->path ?? [],
            'origin'      => $stops->first()?->name,
            'destination' => $stops->count() > 1 ? $stops->last()->name : null,
            'stops'       => $mapped->all(),
            // Paradas del cartel, en el orden del recorrido.
            'sign'        => $mapped->where('on_sign', true)->sortBy('order')->values()->all(),
            'segments'    => $route ? LineBuilder::segmentLinks($route) : [],
        ];
    }
}
