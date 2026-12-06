<?php

use App\Support\RouteCoverage;

/** Trazo recto este-oeste de ~1 km a lat -19,58; los metros norte se convierten con 110540 m/° (igual que la clase). */
function covPath(): array
{
    return [['lat' => -19.58, 'lng' => -65.75], ['lat' => -19.58, 'lng' => -65.74]];
}

function covStop(int $id, float $fraction, float $northM = 0.0): array
{
    return [
        'id' => $id, 'name' => "P$id",
        'latitude' => -19.58 + $northM / 110540,
        'longitude' => -65.75 + 0.01 * $fraction,
    ];
}

test('UT-RouteCoverage: la tolerancia por defecto es 30 m', function () {
    expect(RouteCoverage::TOLERANCE_M)->toBe(30);
});

test('UT-RouteCoverage: sin paradas no hay problemas', function () {
    expect(RouteCoverage::check(covPath(), []))->toBe([]);
});

test('UT-RouteCoverage: paradas sobre el trazo y en orden no dan problemas', function () {
    expect(RouteCoverage::check(covPath(), [covStop(1, 0.0), covStop(2, 0.5), covStop(3, 1.0)]))->toBe([]);
});

test('UT-RouteCoverage: límite de tolerancia (29,9 m cubre; 30,1 m queda lejos)', function () {
    expect(RouteCoverage::check(covPath(), [covStop(1, 0.5, 29.9)]))->toBe([]);

    $problems = RouteCoverage::check(covPath(), [covStop(1, 0.5, 30.1)]);
    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toMatchArray(['stop_id' => 1, 'name' => 'P1', 'kind' => 'lejos', 'distance_m' => 30]);
});

test('UT-RouteCoverage: la tolerancia es configurable por parámetro', function () {
    expect(RouteCoverage::check(covPath(), [covStop(1, 0.5, 50.0)], 60.0))->toBe([])
        ->and(RouteCoverage::check(covPath(), [covStop(1, 0.5, 50.0)], 10.0)[0]['kind'])->toBe('lejos');
});

test('UT-RouteCoverage: una parada fuera de orden se marca «orden» y no mueve el cursor', function () {
    // Trazo de un solo segmento: la parada 2 (t=0,8) ya pasó cuando se evalúa la 3 (t=0,2).
    $problems = RouteCoverage::check(covPath(), [covStop(1, 0.1), covStop(2, 0.8), covStop(3, 0.2), covStop(4, 0.9)]);

    expect($problems)->toHaveCount(1)
        ->and($problems[0])->toMatchArray(['stop_id' => 3, 'kind' => 'orden']);
});

test('UT-RouteCoverage: sin errores en cascada: un problema no desplaza a las demás paradas', function () {
    $problems = RouteCoverage::check(covPath(), [covStop(1, 0.2), covStop(2, 0.5, 500.0), covStop(3, 0.9)]);

    expect(array_column($problems, 'stop_id'))->toBe([2])
        ->and($problems[0]['kind'])->toBe('lejos');
});

test('UT-RouteCoverage: trazo de varios segmentos busca en el primer segmento a tolerancia', function () {
    $path = [['lat' => -19.58, 'lng' => -65.75], ['lat' => -19.58, 'lng' => -65.74], ['lat' => -19.57, 'lng' => -65.74]];
    $stops = [covStop(1, 0.0), ['id' => 2, 'name' => 'P2', 'latitude' => -19.575, 'longitude' => -65.74]];

    expect(RouteCoverage::check($path, $stops))->toBe([]);
});

test('UT-RouteCoverage: trazo con un solo punto o vacío → lejos sin distancia', function (array $path) {
    $problems = RouteCoverage::check($path, [covStop(1, 0.5)]);

    expect($problems)->toHaveCount(1)->and($problems[0]['kind'])->toBe('lejos')->and($problems[0]['distance_m'])->toBeNull();
})->with(['un punto' => [[['lat' => -19.58, 'lng' => -65.75]]], 'vacío' => [[]]]);

test('UT-RouteCoverage: segmento de longitud cero (puntos repetidos) mide a ese punto', function () {
    $path = [['lat' => -19.58, 'lng' => -65.75], ['lat' => -19.58, 'lng' => -65.75]];

    expect(RouteCoverage::check($path, [covStop(1, 0.0, 10.0)]))->toBe([])
        ->and(RouteCoverage::check($path, [covStop(1, 0.0, 100.0)])[0]['kind'])->toBe('lejos');
});

test('UT-RouteCoverage: acepta coordenadas como texto y castea id y nombre', function () {
    $path = [['lat' => '-19.58', 'lng' => '-65.75'], ['lat' => '-19.58', 'lng' => '-65.74']];
    $problems = RouteCoverage::check($path, [['id' => '7', 'name' => 'Lejana', 'latitude' => '-19.50', 'longitude' => '-65.745']]);

    expect($problems[0]['stop_id'])->toBe(7)->and($problems[0]['name'])->toBe('Lejana');
});
