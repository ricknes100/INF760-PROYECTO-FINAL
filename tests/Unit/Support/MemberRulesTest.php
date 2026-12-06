<?php

use App\Support\MemberRules;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

uses(TestCase::class);

function validOne(array $rules, array $data): bool
{
    return ! Validator::make($data, $rules)->fails();
}

test('UT-MemberRules: límites de longitud de la persona (máximo y máximo + 1)', function (string $field, int $max) {
    $rules = MemberRules::person(unique: false);
    $base = ['ci' => '123', 'name' => 'A', 'first_surname' => 'B', 'second_surname' => 'C', 'phone' => '7'];

    expect(validOne($rules, [$field => str_repeat('9', $max)] + $base))->toBeTrue()
        ->and(validOne($rules, [$field => str_repeat('9', $max + 1)] + $base))->toBeFalse();
})->with([
    'ci' => ['ci', MemberRules::CI_MAX],
    'nombres' => ['name', MemberRules::NAME_MAX],
    'apellido paterno' => ['first_surname', MemberRules::NAME_MAX],
    'apellido materno' => ['second_surname', MemberRules::NAME_MAX],
    'teléfono' => ['phone', MemberRules::PHONE_MAX],
]);

test('UT-MemberRules: los campos de la persona son obligatorios', function (string $field) {
    $data = ['ci' => '1', 'name' => 'A', 'first_surname' => 'B', 'second_surname' => 'C', 'phone' => '7'];
    unset($data[$field]);

    expect(validOne(MemberRules::person(unique: false), $data))->toBeFalse();
})->with(['ci', 'name', 'first_surname', 'second_surname', 'phone']);

test('UT-MemberRules: unique solo se incluye cuando se pide', function () {
    expect(MemberRules::person()['ci'])->toContain('unique:people,ci')
        ->and(MemberRules::person(false)['ci'])->not->toContain('unique:people,ci')
        ->and(MemberRules::vehicle()['plate'])->toContain('unique:vehicles,plate')
        ->and(MemberRules::vehicle()['ruat'])->toContain('unique:vehicles,ruat')
        ->and(MemberRules::vehicle(false)['plate'])->not->toContain('unique:vehicles,plate')
        ->and(MemberRules::license()['license_number'])->toContain('unique:licenses,license_number')
        ->and(MemberRules::user()['email'])->toContain('unique:users,email')
        ->and(MemberRules::user(false)['email'])->not->toContain('unique:users,email');
});

test('UT-MemberRules: correo requerido u opcional y formato', function () {
    $required = MemberRules::user(false);
    $optional = MemberRules::user(false, required: false);

    expect(validOne($required, ['email' => 'a@b.co']))->toBeTrue()
        ->and(validOne($required, []))->toBeFalse()
        ->and(validOne($required, ['email' => 'sin-arroba']))->toBeFalse()
        ->and(validOne($optional, []))->toBeTrue()
        ->and(validOne($optional, ['email' => null]))->toBeTrue()
        ->and(validOne($optional, ['email' => 'mal@']))->toBeFalse()
        ->and(MemberRules::user()['email'])->toContain('max:'.MemberRules::EMAIL_MAX);
});

test('UT-MemberRules: datos del afiliado: fechas válidas y estado permitido', function (array $data, bool $ok) {
    expect(validOne(MemberRules::member(), $data))->toBe($ok);
})->with([
    'válido' => [['birth_date' => '1980-01-01', 'affiliation_date' => '2020-01-01', 'status' => 'activo'], true],
    'inactivo' => [['birth_date' => '1980-01-01', 'affiliation_date' => '2020-01-01', 'status' => 'inactivo'], true],
    'suspendido' => [['birth_date' => '1980-01-01', 'affiliation_date' => '2020-01-01', 'status' => 'suspendido'], true],
    'estado inválido' => [['birth_date' => '1980-01-01', 'affiliation_date' => '2020-01-01', 'status' => 'baja'], false],
    'fecha inválida' => [['birth_date' => 'ayer', 'affiliation_date' => '2020-01-01', 'status' => 'activo'], false],
    'sin fecha de afiliación' => [['birth_date' => '1980-01-01', 'status' => 'activo'], false],
]);

test('UT-MemberRules: licencia opcional; el vencimiento es obligatorio solo si hay número', function () {
    $r = MemberRules::license(false);

    expect(validOne($r, []))->toBeTrue()
        ->and(validOne($r, ['license_number' => 'L1', 'expiration_date' => '2030-01-01']))->toBeTrue()
        ->and(validOne($r, ['license_number' => 'L1']))->toBeFalse()
        ->and(validOne($r, ['expiration_date' => '2030-01-01']))->toBeTrue()
        ->and(validOne($r, ['license_number' => str_repeat('1', 20), 'expiration_date' => '2030-01-01']))->toBeTrue()
        ->and(validOne($r, ['license_number' => str_repeat('1', 21), 'expiration_date' => '2030-01-01']))->toBeFalse();
});

test('UT-MemberRules: vehículo: los cuatro datos obligatorios y sus máximos', function () {
    $r = MemberRules::vehicle(false);
    $ok = ['plate' => str_repeat('A', 20), 'brand' => str_repeat('B', 50), 'model' => str_repeat('C', 50), 'ruat' => str_repeat('D', 50)];

    expect(validOne($r, $ok))->toBeTrue();
    foreach (array_keys($ok) as $field) {
        $missing = $ok;
        unset($missing[$field]);
        $over = [$field => $ok[$field].'X'] + $ok;

        expect(validOne($r, $missing))->toBeFalse("falta $field")->and(validOne($r, $over))->toBeFalse("excede $field");
    }
});

test('UT-MemberRules: form() combina persona, usuario, afiliado y licencia; hay mensajes y atributos en español', function () {
    expect(array_keys(MemberRules::form()))->toEqualCanonicalizing(
        ['ci', 'name', 'first_surname', 'second_surname', 'phone', 'email', 'birth_date', 'affiliation_date', 'status', 'license_number', 'expiration_date']
    )->and(MemberRules::messages())->toHaveKeys(['required', 'unique', 'email'])
        ->and(MemberRules::attributes()['ci'])->toBe('CI')
        ->and(MemberRules::STATUSES)->toBe(['activo', 'inactivo', 'suspendido']);
});
