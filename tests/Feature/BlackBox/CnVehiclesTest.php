<?php

use App\Models\Vehicle;

require_once __DIR__.'/../../Helpers/blackbox.php';
require_once __DIR__.'/../../Helpers/assignments.php';

beforeEach(function () {
    cnSetup();
    $this->secretary = cnUser('secretary');
    $this->member = makeEligibleMember();   // ya tiene un vehículo (placa PLn, RUAT Rn)
    $this->existing = Vehicle::first();
});

const CN_VEHICLES = 'Vehículos';

function cnVehicle(array $over = []): array
{
    static $n = 0;
    $n++;

    return $over + ['plate' => "VEH-$n", 'brand' => 'Toyota', 'model' => '2018', 'ruat' => "RUAT-V-$n", 'available' => true];
}

function cnPostVehicle(array $payload, $actor = null): array
{
    return cnResult(test()->actingAs($actor ?? test()->secretary)->from('/members')->post('/members/'.test()->member->id.'/vehicles', $payload));
}

dataset('cn_vehicle_limits', [
    'CN-111 placa de 20 (límite)' => ['CN-111', 'plate', 20, 'ok'], 'CN-112 placa de 21 (límite +1)' => ['CN-112', 'plate', 21, ['plate']],
    'CN-113 RUAT de 50 (límite)' => ['CN-113', 'ruat', 50, 'ok'], 'CN-114 RUAT de 51 (límite +1)' => ['CN-114', 'ruat', 51, ['ruat']],
    'CN-115 marca de 50 (límite)' => ['CN-115', 'brand', 50, 'ok'], 'CN-116 marca de 51 (límite +1)' => ['CN-116', 'brand', 51, ['brand']],
    'CN-117 modelo de 50 (límite)' => ['CN-117', 'model', 50, 'ok'], 'CN-118 modelo de 51 (límite +1)' => ['CN-118', 'model', 51, ['model']],
]);

it('respeta los máximos de longitud del vehículo', function (string $id, string $field, int $len, array|string $expect) {
    cnVerdict(CN_VEHICLES, 'Valores límite', $id, "$field de $len caracteres", $expect, cnPostVehicle(cnVehicle([$field => str_repeat('X', $len)])));
})->with('cn_vehicle_limits');

dataset('cn_vehicle_required', [
    'CN-119 sin placa' => ['CN-119', 'plate'], 'CN-120 sin marca' => ['CN-120', 'brand'], 'CN-121 sin modelo' => ['CN-121', 'model'], 'CN-122 sin RUAT' => ['CN-122', 'ruat'],
]);

it('exige placa, marca, modelo y RUAT', function (string $id, string $field) {
    $payload = cnVehicle();
    unset($payload[$field]);

    cnVerdict(CN_VEHICLES, 'Partición de equivalencia (campo obligatorio)', $id, "falta $field", [$field], cnPostVehicle($payload));
})->with('cn_vehicle_required');

it('CN-123 placa única', function () {
    cnVerdict(CN_VEHICLES, 'Partición de equivalencia (inválida)', 'CN-123', 'placa de un vehículo existente', ['plate'], cnPostVehicle(cnVehicle(['plate' => $this->existing->plate])));
});

it('CN-124 RUAT único', function () {
    cnVerdict(CN_VEHICLES, 'Partición de equivalencia (inválida)', 'CN-124', 'RUAT de un vehículo existente', ['ruat'], cnPostVehicle(cnVehicle(['ruat' => $this->existing->ruat])));
});

it('CN-125 vehículo válido queda disponible y asociado al afiliado', function () {
    $r = cnPostVehicle(cnVehicle(['plate' => 'OK-123', 'ruat' => 'RUAT-OK']));
    $v = Vehicle::where('plate', 'OK-123')->first();

    cnCheck(CN_VEHICLES, 'Partición de equivalencia (válida)', 'CN-125', 'vehículo con datos válidos', 'creado para el afiliado y disponible',
        $v ? "creado, member_id={$v->member_id}, available=".(int) $v->available : cnOutcome($r), $v && $v->member_id === $this->member->id && $v->available);
});

it('CN-126 roles sin vehicles.create', function (string $role) {
    cnVerdict(CN_VEHICLES, 'Partición de equivalencia (rol)', ['manager' => 'CN-126', 'member' => 'CN-127'][$role], "rol $role agrega un vehículo", 403, cnPostVehicle(cnVehicle(), cnUser($role)));
})->with(['manager', 'member']);
