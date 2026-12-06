<?php

use App\Models\Assignment;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../Helpers/blackbox.php';
require_once __DIR__.'/../../Helpers/assignments.php';

const CN_ASSIGN = 'Asignaciones';

beforeEach(function () {
    cnSetup();
    $this->admin = cnUser('admin');
});

function cnRegenerate(array $payload, $actor = null): array
{
    return cnResult(test()->actingAs($actor ?? test()->admin)->from('/assignments')->post('/assignments/regenerate', $payload));
}

it('CN-270 afiliado inactivo o suspendido no recibe línea', function () {
    makeLinePairs(['A', 'B'], true);
    $active = makeEligibleMember('activo');
    $inactive = makeEligibleMember('inactivo');
    $suspended = makeEligibleMember('suspendido');

    $r = cnRegenerate(['date' => today()->toDateString()]);
    $ids = Assignment::where('date', today()->toDateString())->pluck('member_id')->all();

    cnCheck(CN_ASSIGN, 'Tabla de decisión', 'CN-270', '3 afiliados (activo, inactivo, suspendido) y 2 líneas', 'solo el activo asignado',
        cnOutcome($r).'; asignados='.json_encode($ids), $ids === [$active->id] && ! in_array($inactive->id, $ids) && ! in_array($suspended->id, $ids));
});

it('CN-271 afiliado activo sin vehículo disponible no recibe línea', function () {
    makeLinePairs(['A', 'B'], true);
    $withCar = makeEligibleMember('activo');
    makeEligibleMember('activo', false);

    cnRegenerate(['date' => today()->toDateString()]);
    $ids = Assignment::where('date', today()->toDateString())->pluck('member_id')->all();

    cnCheck(CN_ASSIGN, 'Tabla de decisión', 'CN-271', 'afiliado activo sin vehículo', 'solo el que tiene vehículo', 'asignados='.json_encode($ids), $ids === [$withCar->id]);
});

it('CN-272 regeneración idempotente: mismo resultado y sin filas duplicadas', function () {
    makeLinePairs(['A', 'B', 'C'], true);
    foreach (range(1, 4) as $i) {
        makeEligibleMember('activo');
    }
    $date = today()->toDateString();

    // Regenerar cancela las filas anteriores (historial): lo vigente son las «aprobado».
    $approved = fn () => Assignment::where('date', $date)->where('status', 'aprobado')->orderBy('member_id')->get(['member_id', 'line_id'])->toArray();

    cnRegenerate(['date' => $date]);
    $first = $approved();
    cnRegenerate(['date' => $date]);
    $second = $approved();
    $dupes = DB::table('line_member')->where('date', $date)->where('status', 'aprobado')->select('member_id')->groupBy('member_id')->havingRaw('count(*) > 1')->count();
    $cancelled = Assignment::where('date', $date)->where('status', 'cancelado')->count();

    cnCheck(CN_ASSIGN, 'Partición de equivalencia (regla de negocio)', 'CN-272', 'regenerar dos veces el mismo día con 4 afiliados y 3 líneas', 'mismas 4 asignaciones aprobadas, 0 duplicadas vigentes',
        count($first).' y '.count($second)." aprobadas; duplicadas vigentes=$dupes; canceladas (historial)=$cancelled", count($first) === 4 && $first === $second && $dupes === 0);
});

it('CN-273 rotación cíclica: al día siguiente el afiliado pasa a otra línea', function () {
    makeLinePairs(['A', 'B', 'C'], true);
    $m = makeEligibleMember('activo');
    $today = today()->toDateString();
    $tomorrow = today()->addDay()->toDateString();

    cnRegenerate(['date' => $today]);
    cnRegenerate(['date' => $tomorrow]);
    $l1 = assignedLineOn($m, $today);
    $l2 = assignedLineOn($m, $tomorrow);

    cnCheck(CN_ASSIGN, 'Partición de equivalencia (regla de negocio)', 'CN-273', 'misma persona en dos días consecutivos con 3 líneas', 'líneas distintas en días consecutivos', "hoy línea $l1, mañana línea $l2", $l1 !== null && $l2 !== null && $l1 !== $l2);
});

dataset('cn_assign_date', [
    'CN-274 fecha válida' => ['CN-274', '2026-12-06', 'ok'], 'CN-275 sin fecha' => ['CN-275', '', ['date']],
    'CN-276 fecha con formato inválido' => ['CN-276', '06/12/2026', ['date']], 'CN-277 mes 13' => ['CN-277', '2026-13-01', ['date']],
    'CN-278 29 de febrero de año no bisiesto' => ['CN-278', '2027-02-29', ['date']], 'CN-279 texto' => ['CN-279', 'hoy', ['date']],
]);

it('valida la fecha de la regeneración', function (string $id, string $date, array|string $expect) {
    makeLinePairs(['A', 'B'], true);
    makeEligibleMember('activo');

    cnVerdict(CN_ASSIGN, 'Partición de equivalencia', $id, "fecha \"$date\"", $expect, cnRegenerate(['date' => $date]));
})->with('cn_assign_date');

it('CN-280 sin líneas activas no se puede generar', function () {
    makeEligibleMember('activo');

    cnVerdict(CN_ASSIGN, 'Partición de equivalencia (inválida)', 'CN-280', 'sin líneas activas', ['date'], cnRegenerate(['date' => today()->toDateString()]));
});

it('CN-281 sin afiliados elegibles no se puede generar', function () {
    makeLinePairs(['A', 'B'], true);

    cnVerdict(CN_ASSIGN, 'Partición de equivalencia (inválida)', 'CN-281', 'sin afiliados activos', ['date'], cnRegenerate(['date' => today()->toDateString()]));
});

it('roles sin assignments.edit no regeneran', function (string $role, string $id) {
    makeLinePairs(['A', 'B'], true);
    makeEligibleMember('activo');

    cnVerdict(CN_ASSIGN, 'Partición de equivalencia (rol)', $id, "rol $role regenera la asignación", 403, cnRegenerate(['date' => today()->toDateString()], cnUser($role)));
})->with([['manager', 'CN-282'], ['member', 'CN-283']]);
