<?php

use App\Models\Segment;
use App\Models\Stop;

/** Tramo de A a B con 3 puntos de paso sobre la recta; se reutiliza si ya existe. */
function testSegment(Stop $from, Stop $to): Segment
{
    $segment = Segment::where('origin_stop_id', $from->id)->where('destination_stop_id', $to->id)->orderBy('id')->first();

    if (! $segment) {
        $segment = Segment::create([
            'name' => "Tramo {$from->id}-{$to->id}", 'origin_stop_id' => $from->id, 'destination_stop_id' => $to->id,
        ]);
        foreach ([1, 2, 3] as $i) {
            $segment->waypoints()->create([
                'position' => $i,
                'latitude' => round($from->latitude + ($to->latitude - $from->latitude) * $i / 4, 6),
                'longitude' => round($from->longitude + ($to->longitude - $from->longitude) * $i / 4, 6),
            ]);
        }
    }

    return $segment->load(['originStop', 'destinationStop', 'waypoints']);
}

/** Vínculos completos (un tramo por cada par consecutivo) para el payload de un sentido. */
function testLinks(array $stops): array
{
    $stops = array_values($stops);

    return array_map(fn ($i) => [
        'order' => $i, 'segment_id' => testSegment($stops[$i - 1], $stops[$i])->id, 'reversed' => false,
    ], count($stops) > 1 ? range(1, count($stops) - 1) : []);
}

/** Trazo = polilíneas de esos tramos concatenadas. */
function testPath(array $stops): array
{
    $stops = array_values($stops);
    $path = [['lat' => (float) $stops[0]->latitude, 'lng' => (float) $stops[0]->longitude]];

    for ($i = 1; $i < count($stops); $i++) {
        array_push($path, ...array_slice(testSegment($stops[$i - 1], $stops[$i])->polyline(), 1));
    }

    return $path;
}
