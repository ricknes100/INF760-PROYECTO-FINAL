<?php

use App\Models\Assignment;
use App\Models\AssignmentGeneration;
use App\Models\Line;
use App\Models\Member;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AssignmentGenerator;
use App\Support\AssignmentSchedule;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Helpers/assignments.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->generator = app(AssignmentGenerator::class);
});

afterEach(function () {
    Carbon::setTestNow();   // restaura el reloj
});

function afUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

function afMember(): Member
{
    $member = makeEligibleMember();
    $member->user->assignRole('member');

    return $member;
}

// ---------------------------------------------------------------------------
// Elegibilidad
// ---------------------------------------------------------------------------

describe('elegibilidad', function () {
    it('el afiliado activo con vehículo disponible recibe línea', function () {
        makeLinePairs(['A']);
        $member = makeEligibleMember();

        $this->generator->generate(Carbon::parse('2026-03-10'));

        expect(assignedLineOn($member, '2026-03-10'))->not->toBeNull();
    });

    it('no la reciben inactivos, suspendidos, sin vehículo ni con vehículo no disponible', function () {
        makeLinePairs(['A']);
        $inactivo = makeEligibleMember('inactivo');
        $suspendido = makeEligibleMember('suspendido');
        $sinVehiculo = makeEligibleMember('activo', vehicle: false);
        $noDisponible = makeEligibleMember();
        Vehicle::where('member_id', $noDisponible->id)->update(['available' => false]);
        $activo = makeEligibleMember();

        $this->generator->generate(Carbon::parse('2026-03-10'));

        expect(assignedLineOn($activo, '2026-03-10'))->not->toBeNull()
            ->and(assignedLineOn($inactivo, '2026-03-10'))->toBeNull()
            ->and(assignedLineOn($suspendido, '2026-03-10'))->toBeNull()
            ->and(assignedLineOn($sinVehiculo, '2026-03-10'))->toBeNull()
            ->and(assignedLineOn($noDisponible, '2026-03-10'))->toBeNull();
    });
});

// ---------------------------------------------------------------------------
// Ciclo por línea completa
// ---------------------------------------------------------------------------

describe('ciclo por línea completa (ida + vuelta)', function () {
    it('recorre A, B, C, A y nunca asigna un sentido suelto', function () {
        $pairs = makeLinePairs(['A', 'B', 'C']);
        $member = makeEligibleMember();

        foreach (['2026-03-10', '2026-03-11', '2026-03-12', '2026-03-13'] as $day) {
            $this->generator->generate(Carbon::parse($day));
        }

        expect(assignedLineOn($member, '2026-03-10'))->toBe($pairs['A']['ida']->id)
            ->and(assignedLineOn($member, '2026-03-11'))->toBe($pairs['B']['ida']->id)
            ->and(assignedLineOn($member, '2026-03-12'))->toBe($pairs['C']['ida']->id)
            ->and(assignedLineOn($member, '2026-03-13'))->toBe($pairs['A']['ida']->id);

        // Siempre la fila "ida" como representante y una sola asignación por día.
        expect(Assignment::count())->toBe(4)
            ->and(Line::whereIn('id', Assignment::pluck('line_id'))->pluck('direction')->unique()->all())->toBe(['ida']);
    });

    it('un afiliado con historial en una fila "vuelta" continúa en la línea siguiente', function () {
        $pairs = makeLinePairs(['A', 'B', 'C']);
        $member = makeEligibleMember();

        // Historial antiguo que apunta a la fila "vuelta" de B.
        Assignment::create([
            'line_id' => $pairs['B']['vuelta']->id, 'member_id' => $member->id,
            'date' => '2026-03-09', 'status' => 'aprobado',
        ]);

        $this->generator->generate(Carbon::parse('2026-03-10'));

        expect(assignedLineOn($member, '2026-03-10'))->toBe($pairs['C']['ida']->id)
            ->and(Assignment::where('date', '2026-03-09')->value('line_id'))->toBe($pairs['B']['vuelta']->id);   // historial intacto
    });

    it('una línea participa si al menos una de sus filas está activa', function () {
        $pairs = makeLinePairs(['A', 'B', 'C']);
        $pairs['A']['ida']->update(['active' => false]);                       // A: solo la vuelta activa
        $pairs['B']['ida']->update(['active' => false]);
        $pairs['B']['vuelta']->update(['active' => false]);                    // B: ninguna activa
        $member = makeEligibleMember();

        foreach (['2026-03-10', '2026-03-11', '2026-03-12'] as $day) {
            $this->generator->generate(Carbon::parse($day));
        }

        // A (representante = su fila ida, aunque esté inactiva), C, A... y B nunca.
        expect(assignedLineOn($member, '2026-03-10'))->toBe($pairs['A']['ida']->id)
            ->and(assignedLineOn($member, '2026-03-11'))->toBe($pairs['C']['ida']->id)
            ->and(assignedLineOn($member, '2026-03-12'))->toBe($pairs['A']['ida']->id)
            ->and(Assignment::whereIn('line_id', [$pairs['B']['ida']->id, $pairs['B']['vuelta']->id])->count())->toBe(0);
    });

    it('si una línea no tiene ida, el representante es su primera fila', function () {
        $solo = Line::create(['name' => 'Solo', 'direction' => 'vuelta', 'color' => '000', 'active' => true]);
        $member = makeEligibleMember();

        $this->generator->generate(Carbon::parse('2026-03-10'));

        expect(assignedLineOn($member, '2026-03-10'))->toBe($solo->id);
    });

    it('el orden es estable por el id de la fila ida', function () {
        // Se crean en orden C, A: el orden lo define el id de la ida, no el nombre.
        $pairs = makeLinePairs(['C', 'A']);
        $a = makeEligibleMember();
        $b = makeEligibleMember();

        $this->generator->generate(Carbon::parse('2026-03-10'));

        expect(assignedLineOn($a, '2026-03-10'))->toBe($pairs['C']['ida']->id)
            ->and(assignedLineOn($b, '2026-03-10'))->toBe($pairs['A']['ida']->id);
    });
});

// ---------------------------------------------------------------------------
// Idempotencia, índice único y regeneración
// ---------------------------------------------------------------------------

describe('idempotencia y duplicados', function () {
    it('dos ejecuciones el mismo día no duplican', function () {
        makeLinePairs(['A', 'B']);
        makeEligibleMember();
        makeEligibleMember();

        $first = $this->generator->generate(Carbon::parse('2026-03-10'));
        $second = $this->generator->generate(Carbon::parse('2026-03-10'));

        expect($first)->toBe(['created' => true, 'count' => 2])
            ->and($second['created'])->toBeFalse()
            ->and(Assignment::count())->toBe(2)
            ->and(AssignmentGeneration::count())->toBe(1);
    });

    it('el índice único impide dos aprobadas del mismo afiliado y día, pero no canceladas', function () {
        $pairs = makeLinePairs(['A', 'B']);
        $member = makeEligibleMember();
        $row = fn (string $status, string $line = 'A') => [
            'line_id' => $pairs[$line]['ida']->id, 'member_id' => $member->id, 'date' => '2026-03-10', 'status' => $status,
        ];

        Assignment::create($row('aprobado'));

        expect(fn () => Assignment::create($row('aprobado', 'B')))->toThrow(UniqueConstraintViolationException::class);

        Assignment::create($row('cancelado'));
        Assignment::create($row('cancelado', 'B'));
        expect(Assignment::where('member_id', $member->id)->count())->toBe(3);
    });

    it('regenerar cancela las anteriores, conserva el historial y registra al usuario', function () {
        makeLinePairs(['A', 'B', 'C']);
        $member = makeEligibleMember();
        $admin = afUser('admin');

        $this->generator->generate(Carbon::parse('2026-03-10'));
        $result = $this->generator->regenerate(Carbon::parse('2026-03-10'), $admin);

        expect($result['created'])->toBeTrue()
            ->and(Assignment::where('member_id', $member->id)->where('date', '2026-03-10')->where('status', 'cancelado')->count())->toBe(1)
            ->and(Assignment::where('member_id', $member->id)->where('date', '2026-03-10')->where('status', 'aprobado')->count())->toBe(1)
            ->and(AssignmentGeneration::where('type', 'regeneracion')->value('user_id'))->toBe($admin->id)
            ->and(AssignmentGeneration::where('type', 'automatica')->value('user_id'))->toBeNull();
    });
});

// ---------------------------------------------------------------------------
// Zona horaria y scheduler
// ---------------------------------------------------------------------------

describe('zona horaria', function () {
    it('la app usa America/La_Paz', function () {
        expect(config('app.timezone'))->toBe('America/La_Paz');
    });

    it('a las 23:30 locales del día D la asignación pertenece a D', function () {
        makeLinePairs(['A']);
        $member = makeEligibleMember();

        // 23:30 en La Paz = 03:30 UTC del día siguiente.
        Carbon::setTestNow(Carbon::parse('2026-03-10 23:30:00', 'America/La_Paz'));
        expect(now()->utc()->toDateString())->toBe('2026-03-11')
            ->and(today()->toDateString())->toBe('2026-03-10');

        $this->artisan('assignments:generate')->assertSuccessful();

        expect(assignedLineOn($member, '2026-03-10'))->not->toBeNull()
            ->and(Assignment::where('date', '2026-03-11')->count())->toBe(0);
    });
});

describe('programación', function () {
    it('la hora configurada se valida y cae a 00:05 si es inválida', function (mixed $configured, string $expected) {
        config(['sindicato.assignment_time' => $configured]);

        expect(AssignmentSchedule::time())->toBe($expected);
    })->with([
        'válida' => ['03:30', '03:30'],
        'fin del día' => ['23:59', '23:59'],
        'hora fuera de rango' => ['25:00', '00:05'],
        'minutos fuera de rango' => ['10:99', '00:05'],
        'sin cero' => ['3:30', '00:05'],
        'texto' => ['abc', '00:05'],
        'vacía' => ['', '00:05'],
        'nula' => [null, '00:05'],
    ]);

    it('schedule:list muestra assignments:generate a la hora de ASSIGNMENT_TIME', function () {
        $set = function (?string $value) {
            if ($value === null) {
                putenv('ASSIGNMENT_TIME');
                unset($_ENV['ASSIGNMENT_TIME'], $_SERVER['ASSIGNMENT_TIME']);
            } else {
                putenv("ASSIGNMENT_TIME=$value");
                $_ENV['ASSIGNMENT_TIME'] = $_SERVER['ASSIGNMENT_TIME'] = $value;
            }
        };

        try {
            $set('03:30');
            $this->refreshApplication();
            $this->artisan('schedule:list')->expectsOutputToContain('30 3 * * *')->assertSuccessful();
            $expressions = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
                ->filter(fn ($e) => str_contains($e->command, 'assignments:generate'))->pluck('expression')->all();
            expect($expressions)->toBe(['30 3 * * *']);

            $set('esto-no-es-una-hora');
            $this->refreshApplication();
            $this->artisan('schedule:list')->expectsOutputToContain('5 0 * * *')->assertSuccessful();
        } finally {
            $set(null);
            $this->refreshApplication();
        }
    });

    it('se programa en la zona horaria de la app, sin solaparse', function () {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'assignments:generate'));

        expect($event->timezone)->toBe('America/La_Paz')
            ->and($event->withoutOverlapping)->toBeTrue()
            ->and($event->onOneServer)->toBeTrue();
    });
});

// ---------------------------------------------------------------------------
// Respaldo (ensureToday)
// ---------------------------------------------------------------------------

describe('respaldo si no corrió el scheduler', function () {
    it('genera la de hoy si no existe y no duplica si ya existe', function () {
        makeLinePairs(['A', 'B']);
        $member = makeEligibleMember();

        $first = $this->generator->ensureToday();
        $second = $this->generator->ensureToday();

        expect($first)->toBe(['created' => true, 'count' => 1])
            ->and($second['created'])->toBeFalse()
            ->and(Assignment::count())->toBe(1)
            ->and(assignedLineOn($member, today()->toDateString()))->not->toBeNull()
            ->and(AssignmentGeneration::first()->type)->toBe('automatica');
    });

    it('no falla si no hay líneas ni afiliados elegibles', function () {
        expect($this->generator->ensureToday()['created'])->toBeFalse()
            ->and(Assignment::count())->toBe(0);
    });

    it('"Mi línea" y la pantalla de asignaciones generan la de hoy', function () {
        makeLinePairs(['A']);
        $member = afMember();

        $this->actingAs($member->user)->get('/my-line')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('line.label', 'A'));
        expect(Assignment::where('date', today()->toDateString())->count())->toBe(1);

        Assignment::query()->delete();
        $this->actingAs(afUser('secretary'))->get('/assignments')->assertOk();
        expect(Assignment::where('date', today()->toDateString())->count())->toBe(1);
    });
});

// ---------------------------------------------------------------------------
// "Mi línea de hoy" e historial
// ---------------------------------------------------------------------------

describe('Mi línea de hoy', function () {
    it('muestra los dos sentidos con trazo, paradas y cartel', function () {
        makeLinePairs(['A'], withRoutes: true);
        $member = afMember();
        $this->generator->generate(today());

        $this->actingAs($member->user)->get('/my-line')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portal/Line')
                ->where('hasMember', true)
                ->where('line.label', 'A')
                ->where('line.color', '0ea5e9')
                ->has('line.directions.ida.path', 3)
                ->has('line.directions.vuelta.path', 3)
                ->has('line.directions.ida.stops', 3)
                ->where('line.directions.ida.stops.0.on_sign', true)
                ->where('line.directions.vuelta.origin', 'Parada P3')
                ->where('today', today()->toDateString()));
    });

    it('el historial es paginado, solo pasado, de más reciente a más antigua y solo del propio afiliado', function () {
        $pairs = makeLinePairs(['A', 'B']);
        $mine = afMember();
        $other = afMember();

        foreach (range(1, 12) as $d) {
            Assignment::create([
                'line_id' => $pairs[$d % 2 ? 'A' : 'B']['ida']->id, 'member_id' => $mine->id,
                'date' => today()->subDays($d)->toDateString(), 'status' => 'aprobado',
            ]);
        }
        Assignment::create(['line_id' => $pairs['B']['ida']->id, 'member_id' => $other->id,
            'date' => today()->subDay()->toDateString(), 'status' => 'aprobado']);
        Assignment::create(['line_id' => $pairs['A']['ida']->id, 'member_id' => $mine->id,
            'date' => today()->subDays(20)->toDateString(), 'status' => 'cancelado']);   // cancelada: no aparece
        Assignment::create(['line_id' => $pairs['A']['ida']->id, 'member_id' => $mine->id,
            'date' => today()->addDay()->toDateString(), 'status' => 'aprobado']);        // futura: no aparece

        $this->actingAs($mine->user)->get('/my-line')
            ->assertInertia(fn (Assert $page) => $page
                ->has('history.data', 10)
                ->where('history.total', 12)
                ->where('history.data.0.date', today()->subDay()->toDateString())
                ->where('history.data.0.line.label', 'A')
                ->where('history.data.9.date', today()->subDays(10)->toDateString()));

        $this->actingAs($mine->user)->get('/my-line?page=2')
            ->assertInertia(fn (Assert $page) => $page->has('history.data', 2));
    });

    it('el afiliado solo ve lo suyo aunque intente indicar otro en la URL', function () {
        $pairs = makeLinePairs(['A', 'B']);
        $mine = afMember();
        $other = afMember();
        Assignment::create(['line_id' => $pairs['A']['ida']->id, 'member_id' => $mine->id, 'date' => today()->toDateString(), 'status' => 'aprobado']);
        Assignment::create(['line_id' => $pairs['B']['ida']->id, 'member_id' => $other->id, 'date' => today()->toDateString(), 'status' => 'aprobado']);
        Assignment::create(['line_id' => $pairs['B']['ida']->id, 'member_id' => $other->id, 'date' => today()->subDay()->toDateString(), 'status' => 'aprobado']);

        $this->actingAs($mine->user)->get('/my-line?member_id='.$other->id.'&member='.$other->id)
            ->assertInertia(fn (Assert $page) => $page
                ->where('line.label', 'A')
                ->has('history.data', 0));
    });

    it('un usuario sin afiliado asociado recibe un mensaje claro', function () {
        $this->actingAs(afUser('member'))->get('/my-line')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('hasMember', false)->where('line', null)->where('history', null));
    });

    it('el historial no genera consultas N+1', function () {
        $pairs = makeLinePairs(['A']);
        $member = afMember();

        $queries = function (int $days) use ($pairs, $member) {
            Assignment::query()->delete();
            foreach (range(1, $days) as $d) {
                Assignment::create(['line_id' => $pairs['A']['ida']->id, 'member_id' => $member->id,
                    'date' => today()->subDays($d)->toDateString(), 'status' => 'aprobado']);
            }
            $this->actingAs($member->user)->get('/my-line')->assertOk();

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($member->user)->get('/my-line')->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        expect($queries(10))->toBe($queries(3));
    });
});

// ---------------------------------------------------------------------------
// Pantalla de Asignaciones
// ---------------------------------------------------------------------------

describe('pantalla de Asignaciones', function () {
    it('muestra una fila por afiliado con CI, placa y línea, y el conteo por línea', function () {
        $pairs = makeLinePairs(['A', 'B']);
        $m1 = makeEligibleMember();
        $m2 = makeEligibleMember();
        $m3 = makeEligibleMember();
        $this->generator->generate(today());

        $this->actingAs(afUser('secretary'))->get('/assignments')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Assignments/Index')
                ->has('assignments', 3)                       // una fila por afiliado, no por sentido
                ->where('totalAssigned', 3)
                ->has('assignments.0', fn (Assert $row) => $row
                    ->hasAll(['id', 'member_id', 'member', 'ci', 'plate', 'line'])
                    ->where('line.color', '0ea5e9')
                    ->etc())
                ->has('perLine', 2)
                ->where('perLine.0.label', 'A')->where('perLine.0.total', 2)   // M1 y M3
                ->where('perLine.1.label', 'B')->where('perLine.1.total', 1));
    });

    it('filtra por nombre o CI y por línea', function () {
        makeLinePairs(['A', 'B']);
        $m1 = makeEligibleMember();
        $m2 = makeEligibleMember();
        $this->generator->generate(today());
        $m1->person->update(['name' => 'Ñandú', 'first_surname' => 'Quispe']);
        $secretary = afUser('secretary');

        $this->actingAs($secretary)->get('/assignments?search=nandu')   // sin tildes ni mayúsculas
            ->assertInertia(fn (Assert $page) => $page->has('assignments', 1)->where('assignments.0.ci', $m1->person_id)->where('totalAssigned', 2));

        $this->actingAs($secretary)->get('/assignments?search='.$m2->person_id)
            ->assertInertia(fn (Assert $page) => $page->has('assignments', 1)->where('assignments.0.ci', $m2->person_id));

        $this->actingAs($secretary)->get('/assignments?line='.Line::where('name', 'B')->where('direction', 'ida')->value('id'))
            ->assertInertia(fn (Assert $page) => $page->has('assignments', 1)->where('assignments.0.line.label', 'B'));

        $this->actingAs($secretary)->get('/assignments?search=zzzz')
            ->assertInertia(fn (Assert $page) => $page->has('assignments', 0)->where('hasDay', true));
    });

    it('el panel "No asignados" indica el motivo', function () {
        makeLinePairs(['A']);
        makeEligibleMember();
        $inactivo = makeEligibleMember('inactivo');
        $suspendido = makeEligibleMember('suspendido');
        $sinVehiculo = makeEligibleMember('activo', vehicle: false);
        $noDisponible = makeEligibleMember();
        Vehicle::where('member_id', $noDisponible->id)->update(['available' => false]);
        $this->generator->generate(today());

        $response = $this->actingAs(afUser('secretary'))->get('/assignments');
        $reasons = collect($response->viewData('page')['props']['unassigned'])->pluck('reason', 'id')->all();

        expect($reasons)->toBe([
            $inactivo->id => 'Inactivo',
            $suspendido->id => 'Suspendido',
            $sinVehiculo->id => 'Sin vehículo',
            $noDisponible->id => 'Sin vehículo disponible',
        ]);
    });

    it('muestra la hora programada y la última generación', function () {
        makeLinePairs(['A']);
        makeEligibleMember();
        $this->generator->generate(today());

        $this->actingAs(afUser('secretary'))->get('/assignments')
            ->assertInertia(fn (Assert $page) => $page
                ->where('schedule.time', '00:05')
                ->where('schedule.timezone', 'America/La_Paz')
                ->where('schedule.last.type', 'automatica')
                ->where('schedule.last.date', today()->toDateString())
                ->where('schedule.warning', false));
    });

    it('avisa si pasó la hora programada y no hay asignación de hoy', function () {
        // Sin líneas ni afiliados el respaldo no puede generar nada.
        Carbon::setTestNow(Carbon::parse('2026-03-10 10:00:00', 'America/La_Paz'));
        $secretary = afUser('secretary');

        $this->actingAs($secretary)->get('/assignments')
            ->assertInertia(fn (Assert $page) => $page->where('schedule.warning', true));

        // Antes de la hora programada no hay aviso.
        Carbon::setTestNow(Carbon::parse('2026-03-10 00:01:00', 'America/La_Paz'));
        $this->actingAs($secretary)->get('/assignments')
            ->assertInertia(fn (Assert $page) => $page->where('schedule.warning', false));
    });

    it('permisos: el afiliado y el gerente no entran; el secretario ve pero no regenera; el admin sí', function () {
        makeLinePairs(['A']);
        makeEligibleMember();

        foreach (['member', 'manager'] as $role) {
            $this->actingAs(afUser($role))->get('/assignments')->assertForbidden();
        }

        $secretary = afUser('secretary');
        $this->actingAs($secretary)->get('/assignments')->assertOk();
        $this->actingAs($secretary)->post('/assignments/regenerate', ['date' => today()->toDateString()])->assertForbidden();
        $this->actingAs(afUser('manager'))->post('/assignments/regenerate', ['date' => today()->toDateString()])->assertForbidden();

        $this->actingAs(afUser('admin'))->post('/assignments/regenerate', ['date' => today()->toDateString()])
            ->assertRedirect(route('assignments.index', ['date' => today()->toDateString()]));
    });
});
