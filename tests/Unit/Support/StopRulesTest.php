<?php

use App\Models\Stop;
use App\Support\Fold;
use App\Support\StopRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function stopErrors(array $data, ?Stop $ignore = null): array
{
    return Validator::make($data, StopRules::rules($ignore), StopRules::messages())->errors()->toArray();
}

function stopData(array $over = []): array
{
    return $over + ['name' => 'Plaza', 'latitude' => -19.58, 'longitude' => -65.75];
}

test('UT-StopRules: normalizeName colapsa espacios (también internos) y no toca lo que no es texto', function () {
    expect(StopRules::normalizeName("  Plaza   Mayor \t"))->toBe('Plaza Mayor')
        ->and(StopRules::normalizeName(null))->toBeNull()
        ->and(StopRules::normalizeName(7))->toBe(7)
        ->and(Fold::name('  a  b '))->toBe('a b')
        ->and(StopRules::fold('ÁÉÍÓÚ Üñ'))->toBe('aeiou uñ');
});

test('UT-StopRules: nombre de 60 caracteres válido y de 61 inválido', function () {
    expect(stopErrors(stopData(['name' => str_repeat('a', StopRules::NAME_MAX)])))->toBe([])
        ->and(stopErrors(stopData(['name' => str_repeat('a', StopRules::NAME_MAX + 1)])))->toHaveKey('name');
});

test('UT-StopRules: nombre obligatorio', function () {
    expect(stopErrors(stopData(['name' => '']))['name'][0])->toBe('Escribe el nombre de la parada.')
        ->and(stopErrors(['latitude' => -19, 'longitude' => -65]))->toHaveKey('name');
});

test('UT-StopRules: nombre único sin importar mayúsculas, tildes ni espacios; la propia parada se ignora', function () {
    $stop = Stop::create(['name' => 'Plaza Único Café', 'latitude' => -19.5, 'longitude' => -65.7]);

    expect(stopErrors(stopData(['name' => '  PLAZA   único   CAFÉ ']))['name'][0])->toBe('Ya existe una parada con ese nombre.')
        ->and(stopErrors(stopData(['name' => 'plaza unico cafe']))['name'][0])->toBe('Ya existe una parada con ese nombre.')
        ->and(stopErrors(stopData(['name' => 'Plaza Único Café']), $stop))->toBe([])
        ->and(stopErrors(stopData(['name' => 'Otra'])))->toBe([]);
});

test('UT-StopRules: latitud dentro de Bolivia: límites -23 y -9', function (float $lat, bool $ok) {
    expect(stopErrors(stopData(['latitude' => $lat])) === [])->toBe($ok);
})->with([
    'mínimo' => [-23.0, true], 'bajo el mínimo' => [-23.0001, false],
    'máximo' => [-9.0, true], 'sobre el máximo' => [-8.9999, false],
    'ecuador' => [0.0, false], 'hemisferio norte' => [40.0, false],
]);

test('UT-StopRules: longitud dentro de Bolivia: límites -70 y -57', function (float $lng, bool $ok) {
    expect(stopErrors(stopData(['longitude' => $lng])) === [])->toBe($ok);
})->with([
    'mínimo' => [-70.0, true], 'bajo el mínimo' => [-70.0001, false],
    'máximo' => [-57.0, true], 'sobre el máximo' => [-56.9999, false],
    'cero' => [0.0, false],
]);

test('UT-StopRules: coordenadas obligatorias y numéricas con su mensaje', function () {
    $e = stopErrors(['name' => 'X', 'latitude' => 'abc']);

    expect($e['latitude'][0])->toBe('La latitud debe ser un número.')
        ->and($e['longitude'][0])->toBe('Elige la ubicación en el mapa.')
        ->and(stopErrors(stopData(['latitude' => -50]))['latitude'][0])->toBe('La ubicación debe estar dentro de Bolivia.');
});

test('UT-StopRules: foldSql genera REPLACE anidados dentro de LOWER', function () {
    expect(StopRules::foldSql('name'))->toStartWith('LOWER(REPLACE(')->toContain('name');
});

test('UT-StopRules: la unicidad ignora mayúsculas también con la Ñ', function () {
    // Defecto conocido (INC): LOWER() de SQLite no convierte la Ñ, así que en SQLite «Ñandú» y «ñandú» no chocan.
    Stop::create(['name' => 'Plaza Ñandú', 'latitude' => -19.5, 'longitude' => -65.7]);

    expect(stopErrors(stopData(['name' => 'plaza ñandú'])))->toHaveKey('name');
})->group('incidencia');