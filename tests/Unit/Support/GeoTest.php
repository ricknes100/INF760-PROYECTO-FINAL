<?php

use App\Support\Geo;

test('UT-Geo: sin puntos o con un solo punto la distancia es 0', function (array $points) {
    expect(Geo::distanceKm($points))->toBe(0.0);
})->with([
    'vacío' => [[]],
    'un punto' => [[['lat' => -19.58, 'lng' => -65.75]]],
    'dos puntos iguales' => [[['lat' => -19.58, 'lng' => -65.75], ['lat' => -19.58, 'lng' => -65.75]]],
]);

test('UT-Geo: un grado de meridiano o de ecuador mide ~111,19 km (Haversine, R = 6371,0088)', function () {
    expect(Geo::distanceKm([['lat' => 0, 'lng' => 0], ['lat' => 1, 'lng' => 0]]))->toEqualWithDelta(111.195, 0.01)
        ->and(Geo::distanceKm([['lat' => 0, 'lng' => 0], ['lat' => 0, 'lng' => 1]]))->toEqualWithDelta(111.195, 0.01);
});

test('UT-Geo: puntos antípodas dan media circunferencia (se acota asin a 1)', function () {
    expect(Geo::distanceKm([['lat' => 0, 'lng' => 0], ['lat' => 0, 'lng' => 180]]))->toEqualWithDelta(20015.09, 0.05);
});

test('UT-Geo: la distancia es simétrica y se suma por tramos', function () {
    $a = ['lat' => -19.58, 'lng' => -65.75];
    $b = ['lat' => -19.60, 'lng' => -65.73];
    $c = ['lat' => -19.62, 'lng' => -65.70];

    expect(Geo::distanceKm([$a, $b]))->toBe(Geo::distanceKm([$b, $a]))
        ->and(Geo::distanceKm([$a, $b, $c]))->toEqualWithDelta(Geo::distanceKm([$a, $b]) + Geo::distanceKm([$b, $c]), 0.011);
});

test('UT-Geo: acepta coordenadas como texto y redondea a 2 decimales', function () {
    $km = Geo::distanceKm([['lat' => '-19.58', 'lng' => '-65.75'], ['lat' => '-19.59', 'lng' => '-65.75']]);

    expect($km)->toBe(round($km, 2))->toBeGreaterThan(1.0)->toBeLessThan(1.2);
});
