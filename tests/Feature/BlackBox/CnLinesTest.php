<?php

use App\Models\Line;
use App\Support\RouteCoverage;

require_once __DIR__.'/../../Helpers/blackbox.php';

const CN_LINES = 'Líneas';

beforeEach(function () {
    cnSetup();
    $this->admin = cnUser('admin');
    $this->stops = cnStops(3);
});

function cnPostLine(array $payload, $actor = null): array
{
    return cnResult(test()->actingAs($actor ?? test()->admin)->from('/lines')->post('/lines', $payload));
}

dataset('cn_line_identifier', [
    'CN-179 una letra (límite inferior)' => ['CN-179', 'Valores límite', 'identificador "K"', 'K', 'ok'],
    'CN-180 diez letras (límite superior)' => ['CN-180', 'Valores límite', 'identificador de 10 letras', 'ABCDEFGHIJ', 'ok'],
    'CN-181 once letras (límite +1)' => ['CN-181', 'Valores límite', 'identificador de 11 letras', 'ABCDEFGHIJK', ['name']],
    'CN-182 vacío' => ['CN-182', 'Valores límite', 'identificador vacío', '', ['name']],
    'CN-183 con número' => ['CN-183', 'Partición de equivalencia (inválida)', 'identificador "K1"', 'K1', ['name']],
    'CN-184 solo números' => ['CN-184', 'Partición de equivalencia (inválida)', 'identificador "123"', '123', ['name']],
    'CN-185 con símbolo' => ['CN-185', 'Partición de equivalencia (inválida)', 'identificador "K-1/B"', 'K-1/B', ['name']],
    'CN-186 con la palabra línea' => ['CN-186', 'Partición de equivalencia (inválida)', 'identificador "Línea"', 'Línea', ['name']],
    'CN-187 minúsculas con tilde' => ['CN-187', 'Partición de equivalencia (válida)', 'identificador "ñandú" (se guarda en mayúsculas)', 'ñandú', 'ok'],
    'CN-188 con espacios internos' => ['CN-188', 'Partición de equivalencia (inválida)', 'identificador "A B"', 'A B', ['name']],
]);

it('valida el identificador de la línea (1 a 10 letras)', function (string $id, string $technique, string $input, string $name, array|string $expect) {
    cnVerdict(CN_LINES, $technique, $id, $input, $expect, cnPostLine(cnLinePayload($this->stops, ['name' => $name])));
})->with('cn_line_identifier');

it('CN-189 identificador repetido (regla 1:1)', function () {
    cnPostLine(cnLinePayload($this->stops, ['name' => 'REP']));

    cnVerdict(CN_LINES, 'Partición de equivalencia (inválida)', 'CN-189', 'identificador "REP" ya usado', ['name'], cnPostLine(cnLinePayload($this->stops, ['name' => 'REP'])));
    expect(Line::where('name', 'REP')->count())->toBe(2);
});

it('CN-190 identificador repetido sin importar mayúsculas ni tildes', function () {
    cnPostLine(cnLinePayload($this->stops, ['name' => 'ÁLAMO']));

    cnVerdict(CN_LINES, 'Partición de equivalencia (inválida)', 'CN-190', '"alamo" frente a "ÁLAMO"', ['name'], cnPostLine(cnLinePayload($this->stops, ['name' => 'alamo'])));
});

it('CN-191 sentido distinto en ida y vuelta (X/B)', function () {
    $payload = cnLinePayload($this->stops, ['mode' => 'different']);
    unset($payload['name']);
    $payload['ida']['name'] = 'XX';
    $payload['vuelta']['name'] = 'BB';

    cnVerdict(CN_LINES, 'Partición de equivalencia (válida)', 'CN-191', 'mode=different, ida "XX", vuelta "BB"', 'ok', cnPostLine($payload));
    expect(Line::whereIn('name', ['XX', 'BB'])->count())->toBe(2);
});

it('CN-192 sentidos distintos con el mismo identificador en ambos', function () {
    $payload = cnLinePayload($this->stops, ['mode' => 'different']);
    unset($payload['name']);
    $payload['ida']['name'] = 'ZZ';
    $payload['vuelta']['name'] = 'ZZ';

    $r = cnPostLine($payload);
    cnCheck(CN_LINES, 'Partición de equivalencia (inválida)', 'CN-192', 'mode=different con ida y vuelta "ZZ"', 'rechazado o guardado sin repetir identificador',
        cnOutcome($r).'; filas ZZ='.Line::where('name', 'ZZ')->count(), $r['errors'] !== [] || Line::where('name', 'ZZ')->count() === 0);
});

it('falta un sentido', function (string $missing, string $id) {
    $payload = cnLinePayload($this->stops);
    unset($payload[$missing]);

    cnVerdict(CN_LINES, 'Partición de equivalencia (inválida)', $id, "sin el sentido $missing", [$missing], cnPostLine($payload));
})->with([['ida', 'CN-193'], ['vuelta', 'CN-194']]);

dataset('cn_line_stops', [
    'CN-195 dos paradas (mínimo)' => ['CN-195', 'Valores límite', 'sentido con 2 paradas', 2, 'ok'],
    'CN-196 una parada (mínimo -1)' => ['CN-196', 'Valores límite', 'sentido con 1 parada', 1, ['ida.stops']],
    'CN-197 tres paradas' => ['CN-197', 'Partición de equivalencia (válida)', 'sentido con 3 paradas', 3, 'ok'],
]);

it('exige al menos dos paradas por sentido', function (string $id, string $technique, string $input, int $n, array|string $expect) {
    $stops = array_slice($this->stops, 0, $n);
    $payload = cnLinePayload($this->stops);
    $one = [['lat' => (float) $stops[0]->latitude, 'lng' => (float) $stops[0]->longitude], ['lat' => (float) $stops[0]->latitude + 0.0003, 'lng' => (float) $stops[0]->longitude]];
    $payload['ida'] = $n === 1 ? ['path' => $one, 'segments' => [], 'stops' => [['id' => $stops[0]->id, 'inBanner' => true]]] : cnDirection($stops);
    $payload['vuelta'] = cnDirection(array_reverse($n === 1 ? $this->stops : $stops));

    cnVerdict(CN_LINES, $technique, $id, $input, $expect, cnPostLine($payload));
})->with('cn_line_stops');

it('CN-198 parada repetida en el mismo sentido', function () {
    $payload = cnLinePayload($this->stops);
    $payload['ida']['stops'][1]['id'] = $payload['ida']['stops'][0]['id'];

    cnVerdict(CN_LINES, 'Partición de equivalencia (inválida)', 'CN-198', 'la misma parada dos veces', ['ida.stops.1.id'], cnPostLine($payload));
});

it('CN-199 parada inexistente', function () {
    $payload = cnLinePayload($this->stops);
    $payload['ida']['stops'][2]['id'] = 999999;

    cnVerdict(CN_LINES, 'Partición de equivalencia (inválida)', 'CN-199', 'parada con id 999999', ['ida.stops.2.id'], cnPostLine($payload));
});

dataset('cn_line_path', [
    'CN-200 trazo de 1 punto' => ['CN-200', 'trazo de 1 punto', 1, ['ida.path']],
    'CN-201 trazo de 2 puntos (mínimo)' => ['CN-201', 'trazo de 2 puntos', 2, 'ok'],
    'CN-202 trazo de 500 puntos (máximo)' => ['CN-202', 'trazo de 500 puntos', 500, 'ok'],
    'CN-203 trazo de 501 puntos (máximo +1)' => ['CN-203', 'trazo de 501 puntos', 501, ['ida.path']],
]);

it('limita el trazo a 2–500 puntos', function (string $id, string $input, int $points, array|string $expect) {
    [$a, $b] = array_slice($this->stops, 0, 2);
    $A = ['lat' => (float) $a->latitude, 'lng' => (float) $a->longitude];
    $B = ['lat' => (float) $b->latitude, 'lng' => (float) $b->longitude];
    $path = $points === 1 ? [$A] : cnStraightPath($A, $B, $points);

    $payload = cnLinePayload([$a, $b]);
    $payload['ida'] = cnDirection([$a, $b], $path);

    cnVerdict(CN_LINES, 'Valores límite', $id, $input, $expect, cnPostLine($payload));
})->with('cn_line_path');

dataset('cn_line_coords', [
    'CN-204 latitud 90 (límite)' => ['CN-204', 'lat', 90, true], 'CN-205 latitud 90.0001' => ['CN-205', 'lat', 90.0001, false],
    'CN-206 longitud -180 (límite)' => ['CN-206', 'lng', -180, true], 'CN-207 longitud -180.0001' => ['CN-207', 'lng', -180.0001, false],
]);

it('valida el rango de las coordenadas del trazo', function (string $id, string $field, float $value, bool $inRange) {
    $payload = cnLinePayload([$this->stops[0], $this->stops[1]]);
    $payload['ida']['path'][1][$field] = $value;
    $r = cnPostLine($payload);
    $range = array_values(array_filter($r['errors'], fn ($k) => str_contains($k, '.path.1.')));

    cnCheck(CN_LINES, 'Valores límite', $id, "$field = $value en el punto 2 del trazo",
        $inRange ? 'sin error de rango en el punto' : "error de rango en ida.path.1.$field", $range === [] ? 'sin error de rango' : 'error de rango en '.implode(',', $range),
        $inRange ? $range === [] : $range !== []);
})->with('cn_line_coords');

/** Parada B desplazada exactamente $meters en perpendicular al trazo A–B (misma proyección que RouteCoverage). */
function cnCoverage(int $meters): array
{
    [$a, $b] = cnStops(2);
    $path = [['lat' => (float) $a->latitude, 'lng' => (float) $a->longitude], ['lat' => (float) $b->latitude, 'lng' => (float) $b->longitude]];

    $kx = cos(deg2rad($path[0]['lat'])) * 111320;
    $dx = ($path[1]['lng'] - $path[0]['lng']) * $kx;
    $dy = ($path[1]['lat'] - $path[0]['lat']) * 110540;
    $len = hypot($dx, $dy);
    $b->update([
        'longitude' => round($path[1]['lng'] + (-$dy / $len) * $meters / $kx, 7),
        'latitude' => round($path[1]['lat'] + ($dx / $len) * $meters / 110540, 7),
    ]);
    $b->refresh();

    $direct = RouteCoverage::check($path, [
        ['id' => $a->id, 'name' => $a->name, 'latitude' => $a->latitude, 'longitude' => $a->longitude],
        ['id' => $b->id, 'name' => $b->name, 'latitude' => $b->latitude, 'longitude' => $b->longitude],
    ]);

    return [$a, $b, $path, $direct];
}

dataset('cn_line_coverage', [
    'CN-208 parada a 0 m' => ['CN-208', 0, true], 'CN-209 parada a 29 m' => ['CN-209', 29, true],
    'CN-210 parada a 30 m (límite)' => ['CN-210', 30, true], 'CN-211 parada a 31 m' => ['CN-211', 31, false],
    'CN-212 parada a 200 m' => ['CN-212', 200, false],
]);

it('exige que el trazo pase a 30 m o menos de cada parada', function (string $id, int $meters, bool $accepted) {
    [$a, $b, $path, $direct] = cnCoverage($meters);
    $payload = cnLinePayload([$a, $b]);
    $payload['ida'] = cnDirection([$a, $b], $path);
    $payload['vuelta'] = cnDirection([$b, $a], array_reverse($path));

    $r = cnPostLine($payload);
    $coverage = array_values(array_filter($r['errors'], fn ($k) => in_array($k, ['ida.path', 'vuelta.path'], true)));
    $rejected = $coverage !== [];

    cnCheck(CN_LINES, 'Valores límite (tolerancia 30 m)', $id, "parada a $meters m del trazo (RouteCoverage: ".($direct ? $direct[0]['kind'].' a '.$direct[0]['distance_m'].' m' : 'sin problemas').')',
        $accepted ? 'sin error de cobertura' : 'rechazado (error en ida.path)', $rejected ? 'rechazado ('.implode(',', $coverage).')' : 'sin error de cobertura; '.cnOutcome($r), $accepted ? ! $rejected : $rejected);
})->with('cn_line_coverage');

it('color de la línea (3 a 6 dígitos hexadecimales)', function (string $color, bool $ok, string $id) {
    $name = 'C'.str_repeat('X', (int) substr($id, 3) - 212);   // identificador distinto por caso
    $r = cnPostLine(cnLinePayload($this->stops, ['name' => $name, 'color' => $color]));

    cnVerdict(CN_LINES, 'Valores límite', $id, "color \"$color\"", $ok ? 'ok' : ['color'], $r);
})->with([['#0ea5e9', true, 'CN-213'], ['#abc', true, 'CN-214'], ['#ab', false, 'CN-215'], ['#abcdef1', false, 'CN-216'], ['#ggg', false, 'CN-217']]);

it('roles sin lines.create no crean líneas', function (string $role, string $id) {
    cnVerdict(CN_LINES, 'Partición de equivalencia (rol)', $id, "rol $role hace POST /lines", 403, cnPostLine(cnLinePayload($this->stops), cnUser($role)));
})->with([['secretary', 'CN-218'], ['manager', 'CN-219'], ['member', 'CN-220']]);
