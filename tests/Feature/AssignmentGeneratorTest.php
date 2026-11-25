<?php

use App\Models\Assignment;
use App\Models\AssignmentGeneration;
use App\Models\License;
use App\Models\Line;
use App\Models\Member;
use App\Models\Person;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AssignmentGenerator;
use Illuminate\Support\Carbon;
require_once __DIR__.'/../Helpers/assignments.php';

beforeEach(function () {
    $this->generator = app(AssignmentGenerator::class);
});

test('la asignación rota una posición cada día', function () {
    $lines = makeAssignLines(3);
    $a = makeEligibleMember();
    $b = makeEligibleMember();

    foreach (['2026-03-10', '2026-03-11', '2026-03-12', '2026-03-13'] as $day) {
        $this->generator->generate(Carbon::parse($day));
    }

    // Cada afiliado recorre L1→L2→L3→L1 y entre ellos van desfasados.
    expect(assignedLineOn($a, '2026-03-10'))->toBe($lines[0]->id)
        ->and(assignedLineOn($a, '2026-03-11'))->toBe($lines[1]->id)
        ->and(assignedLineOn($a, '2026-03-12'))->toBe($lines[2]->id)
        ->and(assignedLineOn($a, '2026-03-13'))->toBe($lines[0]->id)
        ->and(assignedLineOn($b, '2026-03-10'))->toBe($lines[1]->id)
        ->and(assignedLineOn($b, '2026-03-11'))->toBe($lines[2]->id);
});

test('un afiliado no repite línea en días consecutivos ni tiene dos el mismo día', function () {
    makeAssignLines(4);
    makeEligibleMember();
    makeEligibleMember();
    makeEligibleMember();

    foreach (range(1, 8) as $d) {
        $this->generator->generate(Carbon::parse('2026-05-01')->addDays($d));
    }

    $dups = Assignment::selectRaw('member_id, date, count(*) as c')
        ->groupBy('member_id', 'date')->havingRaw('count(*) > 1')->get()->count();
    expect($dups)->toBe(0);

    Assignment::orderBy('date')->get()->groupBy('member_id')->each(function ($rows) {
        $rows = $rows->values();
        foreach ($rows as $i => $row) {
            if ($i > 0) {
                expect($row->line_id)->not->toBe($rows[$i - 1]->line_id);
            }
        }
    });
});

test('generar dos veces el mismo día es idempotente', function () {
    makeAssignLines(2);
    makeEligibleMember();
    makeEligibleMember();

    $first = $this->generator->generate(Carbon::parse('2026-03-10'));
    $second = $this->generator->generate(Carbon::parse('2026-03-10'));

    expect($first)->toBe(['created' => true, 'count' => 2])
        ->and($second['created'])->toBeFalse()
        ->and(Assignment::count())->toBe(2)
        ->and(AssignmentGeneration::count())->toBe(1);
});

test('no asigna afiliados inactivos, suspendidos ni sin vehículo disponible', function () {
    makeAssignLines(2);
    $activo = makeEligibleMember();
    $inactivo = makeEligibleMember('inactivo');
    $suspendido = makeEligibleMember('suspendido');
    $sinVehiculo = makeEligibleMember('activo', vehicle: false);
    $noDisponible = makeEligibleMember();
    Vehicle::where('member_id', $noDisponible->id)->update(['available' => false]);

    $this->generator->generate(Carbon::parse('2026-03-10'));

    expect(assignedLineOn($activo, '2026-03-10'))->not->toBeNull()
        ->and(assignedLineOn($inactivo, '2026-03-10'))->toBeNull()
        ->and(assignedLineOn($suspendido, '2026-03-10'))->toBeNull()
        ->and(assignedLineOn($sinVehiculo, '2026-03-10'))->toBeNull()
        ->and(assignedLineOn($noDisponible, '2026-03-10'))->toBeNull();
});

test('no asigna líneas inactivas', function () {
    $lines = makeAssignLines(3);
    $lines[1]->update(['active' => false]);
    $member = makeEligibleMember();

    foreach (['2026-03-10', '2026-03-11', '2026-03-12'] as $day) {
        $this->generator->generate(Carbon::parse($day));
    }

    expect(Assignment::where('line_id', $lines[1]->id)->count())->toBe(0)
        ->and(assignedLineOn($member, '2026-03-10'))->toBe($lines[0]->id)
        ->and(assignedLineOn($member, '2026-03-11'))->toBe($lines[2]->id)
        ->and(assignedLineOn($member, '2026-03-12'))->toBe($lines[0]->id);
});

test('el ciclo continúa al cambiar de mes y de año', function () {
    $lines = makeAssignLines(3);
    $member = makeEligibleMember();

    foreach (['2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02'] as $day) {
        $this->generator->generate(Carbon::parse($day));
    }

    expect(assignedLineOn($member, '2026-12-30'))->toBe($lines[0]->id)
        ->and(assignedLineOn($member, '2026-12-31'))->toBe($lines[1]->id)
        ->and(assignedLineOn($member, '2027-01-01'))->toBe($lines[2]->id)
        ->and(assignedLineOn($member, '2027-01-02'))->toBe($lines[0]->id);
});

test('continúa desde la última asignación aunque falten días generados', function () {
    $lines = makeAssignLines(3);
    $member = makeEligibleMember();

    $this->generator->generate(Carbon::parse('2026-02-27')); // L1
    $this->generator->generate(Carbon::parse('2026-03-03')); // salta días: sigue con L2

    expect(assignedLineOn($member, '2026-03-03'))->toBe($lines[1]->id);
});

test('no genera nada sin líneas activas o sin afiliados elegibles', function () {
    makeEligibleMember();
    expect($this->generator->generate(Carbon::parse('2026-03-10'))['created'])->toBeFalse();

    makeAssignLines(2);
    Member::query()->update(['status' => 'inactivo']);
    expect($this->generator->generate(Carbon::parse('2026-03-10'))['created'])->toBeFalse()
        ->and(Assignment::count())->toBe(0);
});

test('el comando assignments:generate genera y no duplica', function () {
    makeAssignLines(2);
    makeEligibleMember();

    $this->artisan('assignments:generate', ['--date' => '2026-03-10'])->assertSuccessful();
    $this->artisan('assignments:generate', ['--date' => '2026-03-10'])->assertSuccessful();

    expect(Assignment::where('date', '2026-03-10')->count())->toBe(1);
    $this->artisan('assignments:generate', ['--date' => 'manana'])->assertFailed();
});

test('el comando está programado cada día', function () {
    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command, 'assignments:generate'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('5 0 * * *');
});

test('regenerar cancela las asignaciones previas del día y registra quién lo hizo', function () {
    makeAssignLines(3);
    makeEligibleMember();
    $admin = User::factory()->create();

    $this->generator->generate(Carbon::parse('2026-03-10'));
    $result = $this->generator->regenerate(Carbon::parse('2026-03-10'), $admin);

    expect($result['created'])->toBeTrue()
        ->and(Assignment::where('date', '2026-03-10')->where('status', 'cancelado')->count())->toBe(1)
        ->and(Assignment::where('date', '2026-03-10')->where('status', 'aprobado')->count())->toBe(1)
        ->and(AssignmentGeneration::where('type', 'regeneracion')->first()->user_id)->toBe($admin->id)
        ->and(AssignmentGeneration::where('type', 'automatica')->first()->user_id)->toBeNull();
});
