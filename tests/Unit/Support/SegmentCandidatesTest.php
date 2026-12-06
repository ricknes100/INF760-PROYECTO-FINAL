<?php

use App\Models\Segment;
use App\Models\Stop;
use App\Support\SegmentCandidates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);
require_once __DIR__.'/../../Helpers/segments.php';

function candStops(int $n): array
{
    return collect(range(1, $n))->map(fn ($i) => Stop::create(['name' => "S$i", 'latitude' => -19.58 - $i / 100, 'longitude' => -65.75 - $i / 100]))->all();
}

test('UT-SegmentCandidates: reachable une origen y destino en ambos sentidos, sin repetidos y ordenado', function () {
    [$a, $b, $c, $d] = candStops(4);
    testSegment($a, $b);
    testSegment($c, $a);
    $dup = testSegment($a, $b);   // reutiliza el existente

    expect(SegmentCandidates::reachable($a->id))->toBe([$b->id, $c->id])
        ->and(SegmentCandidates::reachable($d->id))->toBe([])
        ->and($dup->id)->toBe(Segment::first()->id);
});

test('UT-SegmentCandidates: reachable excluye tramos no disponibles', function () {
    [$a, $b, $c] = candStops(3);
    testSegment($a, $b);
    testSegment($a, $c)->update(['available' => false]);

    expect(SegmentCandidates::reachable($a->id))->toBe([$b->id]);
});

test('UT-SegmentCandidates: between devuelve primero los exactos y luego los invertidos, con polilínea y distancia', function () {
    [$a, $b] = candStops(2);
    $exact = testSegment($a, $b);
    $inverse = Segment::create(['name' => 'Inverso', 'origin_stop_id' => $b->id, 'destination_stop_id' => $a->id]);
    foreach ([1, 2, 3] as $i) {
        $inverse->waypoints()->create(['position' => $i, 'latitude' => -19.60 - $i / 1000, 'longitude' => -65.77]);
    }

    $found = SegmentCandidates::between($a->id, $b->id);

    expect($found)->toHaveCount(2)
        ->and($found[0])->toMatchArray(['id' => $exact->id, 'reversed' => false])
        ->and($found[1])->toMatchArray(['id' => $inverse->id, 'reversed' => true])
        ->and($found[0]['points'])->toHaveCount(5)
        ->and($found[0]['distance_km'])->toBeGreaterThan(0.0)
        // el invertido se recorre de A a B: empieza en la parada A
        ->and($found[1]['points'][0])->toBe(['lat' => (float) $a->latitude, 'lng' => (float) $a->longitude]);
});

test('UT-SegmentCandidates: between ordena el predeterminado primero y omite los no disponibles', function () {
    [$a, $b] = candStops(2);
    $first = testSegment($a, $b);
    $default = Segment::create(['name' => 'Predet', 'origin_stop_id' => $a->id, 'destination_stop_id' => $b->id, 'is_default' => true]);
    $hidden = Segment::create(['name' => 'Oculto', 'origin_stop_id' => $a->id, 'destination_stop_id' => $b->id, 'available' => false]);

    $ids = array_column(SegmentCandidates::between($a->id, $b->id), 'id');

    expect($ids[0])->toBe($default->id)->and($ids)->toContain($first->id)->not->toContain($hidden->id);
});

test('UT-SegmentCandidates: between sin tramos devuelve vacío', function () {
    [$a, $b] = candStops(2);

    expect(SegmentCandidates::between($a->id, $b->id))->toBe([]);
});
