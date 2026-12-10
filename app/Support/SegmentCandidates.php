<?php

namespace App\Support;

use App\Models\Segment;

/** Tramos disponibles para ir de una parada a otra, para el editor de líneas. */
class SegmentCandidates
{
    /** Ids de las paradas a las que se llega desde $from con un tramo disponible (en cualquier sentido). */
    public static function reachable(int $from): array
    {
        $available = fn () => Segment::query()->where('available', true);

        return $available()->where('origin_stop_id', $from)->pluck('destination_stop_id')
            ->concat($available()->where('destination_stop_id', $from)->pluck('origin_stop_id'))
            ->unique()->sort()->values()->all();
    }

    /** Primero los exactos (A→B) y después los invertidos (existe B→A). */
    public static function between(int $from, int $to): array
    {
        $find = fn (int $origin, int $destination, bool $reversed) => Segment::query()
            ->where('origin_stop_id', $origin)
            ->where('destination_stop_id', $destination)
            ->where('available', true)
            ->with(['originStop', 'destinationStop', 'waypoints'])
            ->withCount('routes')
            ->orderByDesc('is_default')
            ->orderByDesc('routes_count')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (Segment $segment) use ($reversed) {
                $points = $segment->polyline($reversed);

                return [
                    'id'          => $segment->id,
                    'name'        => $segment->name,
                    'is_default'  => $segment->is_default,
                    'reversed'    => $reversed,
                    'distance_km' => Geo::distanceKm($points),   // con las coordenadas actuales
                    'points'      => $points,
                ];
            });

        return $find($from, $to, false)->concat($find($to, $from, true))->values()->all();
    }
}
