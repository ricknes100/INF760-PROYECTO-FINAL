<?php

use App\Models\Segment;

require_once __DIR__.'/../../Helpers/blackbox.php';

const CN_SEGMENTS = 'Tramos';

beforeEach(function () {
    cnSetup();
    $this->admin = cnUser('admin');
    [$this->a, $this->b, $this->c] = cnStops(3);
});

function cnWays(int $n, $from, $to): array
{
    return array_map(fn ($i) => [
        'lat' => round(($from->latitude + $to->latitude) / 2 + $i * 0.00005, 6),
        'lng' => round(($from->longitude + $to->longitude) / 2 + $i * 0.00005, 6),
    ], $n > 0 ? range(1, $n) : []);
}

function cnSegData(array $over = []): array
{
    static $n = 0;
    $n++;

    return $over + ['name' => "Tramo BB $n", 'origin_stop_id' => test()->a->id, 'destination_stop_id' => test()->b->id,
        'waypoints' => cnWays(3, test()->a, test()->b), 'available' => true, 'is_default' => false];
}

function cnPostSegment(array $payload, $actor = null): array
{
    return cnResult(test()->actingAs($actor ?? test()->admin)->from('/segments')->post('/segments', $payload));
}

dataset('cn_segment_waypoints', [
    'CN-244 0 puntos de paso' => ['CN-244', 0, ['waypoints']], 'CN-245 1 punto de paso' => ['CN-245', 1, ['waypoints']],
    'CN-246 2 puntos de paso (mínimo -1)' => ['CN-246', 2, ['waypoints']], 'CN-247 3 puntos de paso (mínimo)' => ['CN-247', 3, 'ok'],
    'CN-248 4 puntos de paso (mínimo +1)' => ['CN-248', 4, 'ok'], 'CN-249 498 puntos (máximo)' => ['CN-249', 498, 'ok'],
    'CN-250 499 puntos (máximo +1)' => ['CN-250', 499, ['waypoints']],
]);

it('exige entre 3 y 498 puntos de paso', function (string $id, int $n, array|string $expect) {
    cnVerdict(CN_SEGMENTS, 'Valores límite', $id, "$n puntos de paso", $expect, cnPostSegment(cnSegData(['waypoints' => cnWays($n, $this->a, $this->b)])));
})->with('cn_segment_waypoints');

it('CN-251 origen igual al destino', function () {
    cnVerdict(CN_SEGMENTS, 'Partición de equivalencia (inválida)', 'CN-251', 'origen = destino', ['destination_stop_id'], cnPostSegment(cnSegData(['destination_stop_id' => $this->a->id])));
});

it('CN-252 parada de origen inexistente', function () {
    cnVerdict(CN_SEGMENTS, 'Partición de equivalencia (inválida)', 'CN-252', 'origin_stop_id = 999999', ['origin_stop_id'], cnPostSegment(cnSegData(['origin_stop_id' => 999999])));
});

it('CN-253 tramo duplicado (mismo nombre)', function () {
    cnPostSegment(cnSegData(['name' => 'Tramo Norte']));

    cnVerdict(CN_SEGMENTS, 'Partición de equivalencia (inválida)', 'CN-253', 'mismo nombre "Tramo Norte"', ['name'], cnPostSegment(cnSegData(['name' => 'Tramo Norte'])));
});

it('CN-254 nombre duplicado ignorando mayúsculas, tildes y espacios', function () {
    cnPostSegment(cnSegData(['name' => 'Estación Sur']));

    cnVerdict(CN_SEGMENTS, 'Partición de equivalencia (inválida)', 'CN-254', '"  estacion   SUR "', ['name'], cnPostSegment(cnSegData(['name' => '  estacion   SUR '])));
});

it('CN-255 dos tramos distintos entre el mismo par de paradas (rutas alternativas)', function () {
    cnPostSegment(cnSegData(['name' => 'Ruta corta']));

    cnVerdict(CN_SEGMENTS, 'Partición de equivalencia (válida)', 'CN-255', 'otro tramo A→B con nombre distinto', 'ok', cnPostSegment(cnSegData(['name' => 'Ruta larga'])));
});

dataset('cn_segment_name', [
    'CN-256 nombre de 60 (límite)' => ['CN-256', 60, 'ok'], 'CN-257 nombre de 61 (límite +1)' => ['CN-257', 61, ['name']], 'CN-258 nombre vacío' => ['CN-258', 0, ['name']],
]);

it('limita el nombre del tramo a 60 caracteres', function (string $id, int $len, array|string $expect) {
    cnVerdict(CN_SEGMENTS, 'Valores límite', $id, "nombre de $len caracteres", $expect, cnPostSegment(cnSegData(['name' => str_repeat('T', $len)])));
})->with('cn_segment_name');

it('CN-259 predeterminado único por par: el nuevo desplaza al anterior', function () {
    cnPostSegment(cnSegData(['name' => 'Primero', 'is_default' => true]));
    cnPostSegment(cnSegData(['name' => 'Segundo', 'is_default' => true]));

    $defaults = Segment::where('origin_stop_id', $this->a->id)->where('destination_stop_id', $this->b->id)->where('is_default', true)->pluck('name')->all();
    cnCheck(CN_SEGMENTS, 'Partición de equivalencia (regla de negocio)', 'CN-259', 'dos tramos A→B marcados como predeterminados', 'un solo predeterminado («Segundo»)', count($defaults).' predeterminado(s): '.implode(', ', $defaults), $defaults === ['Segundo']);
});

it('CN-260 el predeterminado de otro par no se toca', function () {
    cnPostSegment(cnSegData(['name' => 'AB', 'is_default' => true]));
    cnPostSegment(cnSegData(['name' => 'BC', 'origin_stop_id' => $this->b->id, 'destination_stop_id' => $this->c->id, 'waypoints' => cnWays(3, $this->b, $this->c), 'is_default' => true]));

    $n = Segment::where('is_default', true)->count();
    cnCheck(CN_SEGMENTS, 'Partición de equivalencia (regla de negocio)', 'CN-260', 'predeterminado en A→B y en B→C', '2 predeterminados (uno por par)', "$n predeterminado(s)", $n === 2);
});

it('CN-261 un tramo no disponible no puede ser predeterminado', function () {
    cnVerdict(CN_SEGMENTS, 'Tabla de decisión', 'CN-261', 'available=false e is_default=true', ['is_default'], cnPostSegment(cnSegData(['available' => false, 'is_default' => true])));
});

it('latitud de un punto de paso en el límite de Bolivia', function (float $lat, bool $ok, string $id) {
    $w = cnWays(3, $this->a, $this->b);
    $w[1]['lat'] = $lat;

    cnVerdict(CN_SEGMENTS, 'Valores límite', $id, "punto de paso con latitud $lat", $ok ? 'ok' : ['waypoints.1.lat'], cnPostSegment(cnSegData(['waypoints' => $w])));
})->with([[-23.0, true, 'CN-262'], [-23.0001, false, 'CN-263'], [-9.0, true, 'CN-264'], [-8.9999, false, 'CN-265']]);

it('CN-266 consulta /segments/lookup entre dos paradas', function () {
    cnPostSegment(cnSegData(['name' => 'Consulta']));

    $r = $this->actingAs($this->admin)->getJson("/segments/lookup?from={$this->a->id}&to={$this->b->id}");
    cnCheck(CN_SEGMENTS, 'Partición de equivalencia (válida)', 'CN-266', "GET lookup from={$this->a->id}&to={$this->b->id}", 'HTTP 200 con el tramo', 'HTTP '.$r->getStatusCode().'; '.substr($r->getContent(), 0, 80), $r->getStatusCode() === 200 && str_contains($r->getContent(), 'Consulta'));
});

it('roles sin segments.create', function (string $role, string $id) {
    cnVerdict(CN_SEGMENTS, 'Partición de equivalencia (rol)', $id, "rol $role crea un tramo", 403, cnPostSegment(cnSegData(), cnUser($role)));
})->with([['secretary', 'CN-267'], ['manager', 'CN-268'], ['member', 'CN-269']]);
