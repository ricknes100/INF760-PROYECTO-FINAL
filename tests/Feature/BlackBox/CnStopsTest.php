<?php

use App\Models\Stop;

require_once __DIR__.'/../../Helpers/blackbox.php';

const CN_STOPS = 'Paradas';

beforeEach(function () {
    cnSetup();
    $this->admin = cnUser('admin');
});

function cnPostStop(array $over = [], $actor = null): array
{
    static $n = 0;
    $n++;

    return cnResult(test()->actingAs($actor ?? test()->admin)->from('/stops')->post('/stops', $over + ['name' => "Parada BB $n", 'latitude' => -19.58, 'longitude' => -65.75]));
}

dataset('cn_stop_coords', [
    'CN-221 latitud -23 (límite)' => ['CN-221', 'latitude', -23, 'ok'], 'CN-222 latitud -23.0001 (fuera)' => ['CN-222', 'latitude', -23.0001, ['latitude']],
    'CN-223 latitud -9 (límite)' => ['CN-223', 'latitude', -9, 'ok'], 'CN-224 latitud -8.9999 (fuera)' => ['CN-224', 'latitude', -8.9999, ['latitude']],
    'CN-225 longitud -70 (límite)' => ['CN-225', 'longitude', -70, 'ok'], 'CN-226 longitud -70.0001 (fuera)' => ['CN-226', 'longitude', -70.0001, ['longitude']],
    'CN-227 longitud -57 (límite)' => ['CN-227', 'longitude', -57, 'ok'], 'CN-228 longitud -56.9999 (fuera)' => ['CN-228', 'longitude', -56.9999, ['longitude']],
    'CN-229 latitud no numérica' => ['CN-229', 'latitude', 'norte', ['latitude']], 'CN-230 longitud vacía' => ['CN-230', 'longitude', '', ['longitude']],
    'CN-231 latitud positiva' => ['CN-231', 'latitude', 19.58, ['latitude']],
]);

it('valida las coordenadas de la parada (Bolivia: lat -23/-9, lng -70/-57)', function (string $id, string $field, mixed $value, array|string $expect) {
    cnVerdict(CN_STOPS, 'Valores límite', $id, "$field = ".var_export($value, true), $expect, cnPostStop([$field => $value]));
})->with('cn_stop_coords');

dataset('cn_stop_name', [
    'CN-232 nombre de 1 carácter' => ['CN-232', 'Valores límite', 'nombre de 1 carácter', 1, 'ok'],
    'CN-233 nombre de 60 (límite)' => ['CN-233', 'Valores límite', 'nombre de 60 caracteres', 60, 'ok'],
    'CN-234 nombre de 61 (límite +1)' => ['CN-234', 'Valores límite', 'nombre de 61 caracteres', 61, ['name']],
    'CN-235 nombre vacío' => ['CN-235', 'Valores límite', 'nombre vacío', 0, ['name']],
]);

it('valida la longitud del nombre de la parada', function (string $id, string $technique, string $input, int $len, array|string $expect) {
    cnVerdict(CN_STOPS, $technique, $id, $input, $expect, cnPostStop(['name' => str_repeat('P', $len)]));
})->with('cn_stop_name');

it('CN-236 nombre único', function () {
    cnPostStop(['name' => 'Plaza Mayor']);

    cnVerdict(CN_STOPS, 'Partición de equivalencia (inválida)', 'CN-236', 'mismo nombre "Plaza Mayor"', ['name'], cnPostStop(['name' => 'Plaza Mayor']));
});

it('nombre único sin importar mayúsculas, tildes ni espacios sobrantes', function (string $variant, string $id) {
    cnPostStop(['name' => 'Estación Sur']);

    cnVerdict(CN_STOPS, 'Partición de equivalencia (inválida)', $id, "variante \"$variant\" de \"Estación Sur\"", ['name'], cnPostStop(['name' => $variant]));
})->with([['ESTACION SUR', 'CN-237'], ['  estación   sur ', 'CN-238'], ['estacion sur', 'CN-239']]);

it('roles sin stops.create', function (string $role, string $id) {
    cnVerdict(CN_STOPS, 'Partición de equivalencia (rol)', $id, "rol $role crea una parada", 403, cnPostStop([], cnUser($role)));
})->with([['secretary', 'CN-240'], ['manager', 'CN-241'], ['member', 'CN-242']]);

it('CN-243 parada en uso por una línea no se puede eliminar', function () {
    [$a, $b] = cnStops(2);
    $this->actingAs($this->admin)->post('/lines', cnLinePayload([$a, $b]));

    $r = cnResult($this->actingAs($this->admin)->from('/stops')->delete("/stops/{$a->id}"));

    cnCheck(CN_STOPS, 'Partición de equivalencia (regla de negocio)', 'CN-243', 'eliminar una parada usada por una línea', 'rechazada y la parada sigue existiendo', cnOutcome($r).'; existe='.(Stop::find($a->id) ? 'sí' : 'no'),
        Stop::find($a->id) !== null);
});
