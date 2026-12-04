<?php

namespace App\Support;

use App\Models\Segment;
use App\Models\Stop;
use Illuminate\Support\Facades\DB;

/** Escritura de un tramo: distancia calculada en el servidor y un solo predeterminado por par. */
class SegmentWriter
{
    public static function save(Segment $segment, array $data): Segment
    {
        return DB::transaction(function () use ($segment, $data) {
            $waypoints = array_values($data['waypoints']);
            $point = fn (Stop $stop) => ['lat' => (float) $stop->latitude, 'lng' => (float) $stop->longitude];

            $segment->fill([
                'name'                => $data['name'],
                'origin_stop_id'      => $data['origin_stop_id'],
                'destination_stop_id' => $data['destination_stop_id'],
                'available'           => $data['available'],
                'is_default'          => $data['is_default'],
                'distance_km'         => Geo::distanceKm([
                    $point(Stop::findOrFail($data['origin_stop_id'])),
                    ...$waypoints,
                    $point(Stop::findOrFail($data['destination_stop_id'])),
                ]),
            ]);

            // Antes de guardar: el índice parcial no admite dos predeterminados a la vez.
            if ($segment->is_default) {
                Segment::where('origin_stop_id', $segment->origin_stop_id)
                    ->where('destination_stop_id', $segment->destination_stop_id)
                    ->when($segment->exists, fn ($q) => $q->whereKeyNot($segment->id))
                    ->update(['is_default' => false]);
            }

            $segment->save();
            $segment->waypoints()->delete();
            $segment->waypoints()->createMany(array_map(fn ($p, $i) => [
                'position' => $i + 1, 'latitude' => (float) $p['lat'], 'longitude' => (float) $p['lng'],
            ], $waypoints, array_keys($waypoints)));

            return $segment;
        });
    }
}
