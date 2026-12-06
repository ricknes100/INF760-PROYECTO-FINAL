<?php

use App\Models\Assignment;
use App\Models\AssignmentGeneration;
use App\Models\Line;
use App\Models\User;
use App\Support\AssignmentGenerator;
use App\Support\LinePairing;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);
require_once __DIR__.'/../../Helpers/assignments.php';

beforeEach(fn () => $this->gen = new AssignmentGenerator);

test('UT-AssignmentGenerator: ciclo de rotación y reinicio tras la última línea', function () {
    $lines = makeAssignLines(3);
    $m = makeEligibleMember();

    foreach (['2026-03-10', '2026-03-11', '2026-03-12', '2026-03-13'] as $d) {
        $this->gen->generate(Carbon::parse($d));
    }

    expect(array_map(fn ($d) => assignedLineOn($m, $d), ['2026-03-10', '2026-03-11', '2026-03-12', '2026-03-13']))
        ->toBe([$lines[0]->id, $lines[1]->id, $lines[2]->id, $lines[0]->id]);
});

test('UT-AssignmentGenerator: con una sola línea el afiliado repite esa línea', function () {
    $line = makeAssignLines(1)[0];
    $m = makeEligibleMember();

    $this->gen->generate(Carbon::parse('2026-03-10'));
    $this->gen->generate(Carbon::parse('2026-03-11'));

    expect(assignedLineOn($m, '2026-03-11'))->toBe($line->id);
});

test('UT-AssignmentGenerator: omite afiliados inactivos, suspendidos, sin vehículo o con vehículo no disponible', function () {
    makeAssignLines(2);
    $ok = makeEligibleMember();
    makeEligibleMember('inactivo');
    makeEligibleMember('suspendido');
    makeEligibleMember('activo', vehicle: false);
    $unavailable = makeEligibleMember();
    $unavailable->vehicles()->update(['available' => false]);

    $r = $this->gen->generate(Carbon::parse('2026-03-10'));

    expect($r)->toBe(['created' => true, 'count' => 1])
        ->and(Assignment::pluck('member_id')->all())->toBe([$ok->id]);
});

test('UT-AssignmentGenerator: sin líneas o sin afiliados elegibles no escribe nada, tampoco al regenerar', function () {
    $user = User::factory()->create();
    makeEligibleMember();

    expect($this->gen->generate(Carbon::parse('2026-03-10')))->toBe(['created' => false, 'count' => 0])
        ->and(AssignmentGeneration::count())->toBe(0);

    makeAssignLines(2);
    $this->gen->generate(Carbon::parse('2026-03-10'));
    \App\Models\Member::query()->update(['status' => 'inactivo']);

    expect($this->gen->regenerate(Carbon::parse('2026-03-10'), $user))->toBe(['created' => false, 'count' => 0])
        ->and(Assignment::where('status', 'aprobado')->count())->toBe(1);   // no se canceló nada
});

test('UT-AssignmentGenerator: idempotente: la segunda generación del día no duplica', function () {
    makeAssignLines(2);
    makeEligibleMember();

    $first = $this->gen->generate(Carbon::parse('2026-03-10'));
    $second = $this->gen->generate(Carbon::parse('2026-03-10'));

    expect($first['created'])->toBeTrue()->and($second)->toBe(['created' => false, 'count' => 0])
        ->and(Assignment::count())->toBe(1)->and(AssignmentGeneration::count())->toBe(1);
});

test('UT-AssignmentGenerator: regenerar cancela las aprobadas (historial), crea una generación «regeneracion» con su autor y repite el resultado', function () {
    makeAssignLines(3);
    $m = makeEligibleMember();
    $user = User::factory()->create();
    $this->gen->generate(Carbon::parse('2026-03-10'));
    $before = assignedLineOn($m, '2026-03-10');

    $r = $this->gen->regenerate(Carbon::parse('2026-03-10'), $user);

    expect($r)->toBe(['created' => true, 'count' => 1])
        ->and(Assignment::where('status', 'cancelado')->count())->toBe(1)
        ->and(Assignment::where('status', 'aprobado')->count())->toBe(1)
        ->and(assignedLineOn($m, '2026-03-10'))->toBe($before)
        ->and(AssignmentGeneration::where('type', 'regeneracion')->first()->user_id)->toBe($user->id);
});

test('UT-AssignmentGenerator: si la línea anterior ya no participa, el afiliado arranca por su posición', function () {
    $lines = makeAssignLines(3);
    $a = makeEligibleMember();
    $b = makeEligibleMember();
    $this->gen->generate(Carbon::parse('2026-03-10'));
    Line::whereKey($lines[0]->id)->update(['active' => false]);   // A tenía L1

    $this->gen->generate(Carbon::parse('2026-03-11'));

    // participan L2 y L3; A (posición 0, sin referencia válida) → L2; B tenía L2 → L3
    expect(assignedLineOn($a, '2026-03-11'))->toBe($lines[1]->id)
        ->and(assignedLineOn($b, '2026-03-11'))->toBe($lines[2]->id);
});

test('UT-AssignmentGenerator: lineGroups agrupa por pareja, usa la ida como representante y ordena', function () {
    $pairs = makeLinePairs(['A', 'B']);
    $solo = Line::create(['name' => 'S', 'direction' => 'vuelta', 'color' => '0', 'active' => true]);

    [$reps, $groupOf] = $this->gen->lineGroups();

    expect($reps)->toBe([$pairs['A']['ida']->id, $pairs['B']['ida']->id, $solo->id])
        ->and($groupOf[$pairs['A']['vuelta']->id])->toBe($pairs['A']['ida']->id)
        ->and($groupOf[$solo->id])->toBe($solo->id);
});

test('UT-AssignmentGenerator: una línea participa si al menos un sentido está activo y no si ambos están inactivos', function () {
    $pairs = makeLinePairs(['A', 'B']);
    $pairs['A']['ida']->update(['active' => false]);                 // la vuelta sigue activa
    $pairs['B']['ida']->update(['active' => false]);
    $pairs['B']['vuelta']->update(['active' => false]);

    [$reps] = $this->gen->lineGroups();

    expect($reps)->toBe([$pairs['A']['ida']->id]);
});

test('UT-AssignmentGenerator: el historial apuntando a la fila «vuelta» continúa el ciclo desde su representante', function () {
    $pairs = makeLinePairs(['A', 'B']);
    $m = makeEligibleMember();
    DB::table('line_member')->insert([
        'line_id' => $pairs['A']['vuelta']->id, 'member_id' => $m->id, 'date' => '2026-03-09',
        'status' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->gen->generate(Carbon::parse('2026-03-10'));

    expect(assignedLineOn($m, '2026-03-10'))->toBe($pairs['B']['ida']->id);
});

test('UT-AssignmentGenerator: el historial cancelado o posterior a la fecha no cuenta', function () {
    $lines = makeAssignLines(3);
    $m = makeEligibleMember();
    foreach ([['2026-03-09', 'cancelado', $lines[1]->id], ['2026-03-11', 'aprobado', $lines[1]->id]] as [$d, $s, $l]) {
        DB::table('line_member')->insert(['line_id' => $l, 'member_id' => $m->id, 'date' => $d, 'status' => $s, 'created_at' => now(), 'updated_at' => now()]);
    }

    $this->gen->generate(Carbon::parse('2026-03-10'));

    expect(assignedLineOn($m, '2026-03-10'))->toBe($lines[0]->id);   // sin historial válido: posición 0
});

test('UT-AssignmentGenerator: ensureToday genera hoy y es idempotente', function () {
    Carbon::setTestNow('2026-03-10 08:00:00');
    makeAssignLines(2);
    makeEligibleMember();

    expect($this->gen->ensureToday())->toBe(['created' => true, 'count' => 1])
        ->and($this->gen->ensureToday())->toBe(['created' => false, 'count' => 0]);

    Carbon::setTestNow();
});

test('UT-AssignmentGenerator: ensureToday nunca lanza: ante una excepción devuelve created=false', function () {
    $gen = Mockery::mock(AssignmentGenerator::class)->makePartial();
    $gen->shouldReceive('generate')->andThrow(new RuntimeException('fallo simulado'));

    expect($gen->ensureToday())->toBe(['created' => false, 'count' => 0]);
});

test('UT-AssignmentGenerator: una violación del índice único (ejecución simultánea) se trata como «ya generado»', function () {
    makeAssignLines(1);
    makeEligibleMember();
    DB::partialMock()->shouldReceive('transaction')->once()
        ->andThrow(new UniqueConstraintViolationException('sqlite', 'insert', [], new Exception('dup')));

    expect($this->gen->generate(Carbon::parse('2026-03-10')))->toBe(['created' => false, 'count' => 0]);
});
