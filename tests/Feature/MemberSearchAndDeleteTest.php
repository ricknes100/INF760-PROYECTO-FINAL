<?php

use App\Models\Charge;
use App\Models\License;
use App\Models\Line;
use App\Models\Member;
use App\Models\Payment;
use App\Models\Person;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function msUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

/** Afiliado completo: persona + licencia + usuario (rol member) y, opcionalmente, un vehículo. */
function msMember(string $ci, string $name, string $first, string $second, string $status = 'activo', bool $vehicle = true): Member
{
    $person = Person::create([
        'ci' => $ci, 'name' => $name, 'first_surname' => $first,
        'second_surname' => $second, 'phone' => '70000000',
    ]);
    $license = License::create(['license_number' => "LIC$ci", 'expiration_date' => '2030-01-01']);
    $member = Member::create([
        'person_id' => $person->ci,
        'user_id' => msUser('member')->id,
        'license_id' => $license->license_number,
        'birth_date' => '1985-05-05',
        'affiliation_date' => '2020-01-01',
        'status' => $status,
    ]);

    if ($vehicle) {
        Vehicle::create([
            'member_id' => $member->id, 'plate' => "P$ci", 'brand' => 'Toyota Coaster',
            'model' => '2015', 'ruat' => "R$ci", 'available' => true,
        ]);
    }

    return $member;
}

/** CIs devueltos por el listado, ordenados. */
function msListedCis($response): array
{
    $cis = collect($response->viewData('page')['props']['members']['data'])
        ->pluck('person.ci')->sort()->values()->all();

    return $cis;
}

function msSearch($test, array $query)
{
    return msListedCis($test->actingAs($test->secretary)->get('/members?'.http_build_query($query)));
}

// ---------------------------------------------------------------------------
// A) Búsqueda y filtros
// ---------------------------------------------------------------------------

describe('búsqueda y filtros', function () {
    beforeEach(function () {
        msMember('1111111', 'Juan Carlos', 'Pérez', 'Mamani', 'activo');
        msMember('2222222', 'María Luisa', 'Quispe', 'Flores', 'inactivo');
        msMember('3333333', 'Pedro', 'Perez', 'Rojas', 'suspendido');
        msMember('4444444', 'Juan', 'Vargas', 'Copa', 'activo');
        $this->secretary = msUser('secretary');
    });

    test('sin filtros lista a todos', function () {
        expect(msSearch($this, []))->toBe(['1111111', '2222222', '3333333', '4444444']);
    });

    test('busca por nombre, sin distinguir mayúsculas', function () {
        expect(msSearch($this, ['search' => 'JUAN']))->toBe(['1111111', '4444444'])
            ->and(msSearch($this, ['search' => 'maría']))->toBe(['2222222']);
    });

    test('busca por apellido paterno y materno, sin distinguir tildes', function () {
        expect(msSearch($this, ['search' => 'perez']))->toBe(['1111111', '3333333'])
            ->and(msSearch($this, ['search' => 'PÉREZ']))->toBe(['1111111', '3333333'])
            ->and(msSearch($this, ['search' => 'mamani']))->toBe(['1111111'])
            ->and(msSearch($this, ['search' => 'flores']))->toBe(['2222222']);
    });

    test('busca por CI (completo o parcial)', function () {
        expect(msSearch($this, ['search' => '3333333']))->toBe(['3333333'])
            ->and(msSearch($this, ['search' => '2222']))->toBe(['2222222']);
    });

    test('busca por nombre completo, en cualquier orden', function () {
        expect(msSearch($this, ['search' => 'juan perez']))->toBe(['1111111'])
            ->and(msSearch($this, ['search' => 'perez juan']))->toBe(['1111111'])
            ->and(msSearch($this, ['search' => 'Juan Carlos Pérez Mamani']))->toBe(['1111111'])
            ->and(msSearch($this, ['search' => '  juan   vargas  ']))->toBe(['4444444']);
    });

    test('sin coincidencias devuelve una lista vacía', function () {
        expect(msSearch($this, ['search' => 'zzzz']))->toBe([])
            ->and(msSearch($this, ['search' => 'juan zzzz']))->toBe([]);
    });

    test('filtra por estado', function () {
        expect(msSearch($this, ['status' => 'activo']))->toBe(['1111111', '4444444'])
            ->and(msSearch($this, ['status' => 'inactivo']))->toBe(['2222222'])
            ->and(msSearch($this, ['status' => 'suspendido']))->toBe(['3333333'])
            ->and(msSearch($this, ['status' => '']))->toBe(['1111111', '2222222', '3333333', '4444444']);
    });

    test('combina búsqueda y estado', function () {
        expect(msSearch($this, ['search' => 'juan', 'status' => 'activo']))->toBe(['1111111', '4444444'])
            ->and(msSearch($this, ['search' => 'perez', 'status' => 'activo']))->toBe(['1111111'])
            ->and(msSearch($this, ['search' => 'perez', 'status' => 'suspendido']))->toBe(['3333333'])
            ->and(msSearch($this, ['search' => 'perez', 'status' => 'inactivo']))->toBe([]);
    });

    test('un estado inválido es rechazado', function () {
        $this->actingAs($this->secretary)->get('/members?status=otro')->assertSessionHasErrors('status');
    });

    test('devuelve los filtros aplicados', function () {
        $props = $this->actingAs($this->secretary)->get('/members?search=juan&status=activo')->viewData('page')['props'];

        expect($props['filters'])->toBe(['search' => 'juan', 'status' => 'activo', 'per_page' => 10]);
    });

    test('la paginación conserva búsqueda y estado', function () {
        foreach (range(1, 12) as $i) {
            msMember((string) (5000000 + $i), 'Zeta', "Apellido$i", 'Uno', 'activo', vehicle: false);
        }

        $props = $this->actingAs($this->secretary)->get('/members?search=zeta&status=activo')->viewData('page')['props'];

        expect($props['members']['data'])->toHaveCount(10)
            ->and($props['members']['total'])->toBe(12)
            ->and($props['members']['next_page_url'])->toContain('search=zeta')->toContain('status=activo');

        $page2 = $this->actingAs($this->secretary)->get('/members?search=zeta&status=activo&page=2');
        expect($page2->viewData('page')['props']['members']['data'])->toHaveCount(2);
    });
});

// ---------------------------------------------------------------------------
// B) Eliminar sin datos huérfanos
// ---------------------------------------------------------------------------

/** Cuenta de registros huérfanos o colgantes para un afiliado ya eliminado. */
function msOrphans(object $gone): array
{
    return [
        'vehicles' => Vehicle::where('member_id', $gone->id)->count(),
        'line_member' => DB::table('line_member')->where('member_id', $gone->id)->count(),
        'license' => License::where('license_number', $gone->license_id)->count(),
        'user' => User::where('id', $gone->user_id)->count(),
        'person' => Person::where('ci', $gone->person_id)->count(),
    ];
}

describe('eliminar afiliados', function () {
    test('un afiliado sin pagos se elimina con todos sus datos, sin huérfanos', function () {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani');
        $other = msMember('2222222', 'Ana', 'Quispe', 'Flores');
        $line = Line::create(['name' => 'L1', 'direction' => 'ida', 'color' => '#000', 'active' => true]);
        $member->lines()->attach($line->id, ['date' => '2026-03-10', 'status' => 'aprobado']);
        $other->lines()->attach($line->id, ['date' => '2026-03-10', 'status' => 'aprobado']);
        $gone = (object) $member->only(['id', 'license_id', 'user_id', 'person_id']);

        $from = route('members.index', ['page' => 2, 'status' => 'activo']);

        $this->actingAs(msUser('admin'))
            ->from($from)
            ->delete("/members/{$member->id}")
            ->assertRedirect($from)
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        expect(Member::find($member->id))->toBeNull()
            ->and(msOrphans($gone))->toBe(['vehicles' => 0, 'line_member' => 0, 'license' => 0, 'user' => 0, 'person' => 0]);

        // El otro afiliado y sus datos permanecen intactos.
        expect(Member::find($other->id))->not->toBeNull()
            ->and(Vehicle::where('member_id', $other->id)->count())->toBe(1)
            ->and(DB::table('line_member')->where('member_id', $other->id)->count())->toBe(1)
            ->and(License::where('license_number', $other->license_id)->exists())->toBeTrue()
            ->and(User::find($other->user_id))->not->toBeNull()
            ->and(Person::find($other->person_id))->not->toBeNull();

        // Consulta global: no queda ningún registro sin afiliado dueño.
        expect(Vehicle::whereNotIn('member_id', Member::pluck('id'))->count())->toBe(0)
            ->and(DB::table('line_member')->whereNotIn('member_id', Member::pluck('id'))->count())->toBe(0)
            ->and(License::whereNotIn('license_number', Member::pluck('license_id'))->count())->toBe(0)
            ->and(Person::whereNotIn('ci', Member::pluck('person_id'))->count())->toBe(0)
            ->and(User::role('member')->where('email', '!=', 'afiliado@sindicato.com')->whereNotIn('id', Member::pluck('user_id'))->count())->toBe(0);
    });

    test('un afiliado sin vehículos ni licencia compartida se elimina igual', function () {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani', vehicle: false);

        $from = route('members.index', ['page' => 2, 'status' => 'activo']);
        $this->actingAs(msUser('admin'))->from($from)->delete("/members/{$member->id}")->assertRedirect($from);

        expect(Member::count())->toBe(0)->and(Person::count())->toBe(0)->and(License::count())->toBe(0);
    });

    test('una licencia compartida con otro afiliado no se borra', function () {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani');
        $other = msMember('2222222', 'Ana', 'Quispe', 'Flores');
        $other->update(['license_id' => $member->license_id]);

        $this->actingAs(msUser('admin'))->delete("/members/{$member->id}");

        expect(Member::find($member->id))->toBeNull()
            ->and(License::where('license_number', $member->license_id)->exists())->toBeTrue()
            ->and(Member::find($other->id)->license_id)->toBe($member->license_id);
    });

    test('un usuario con otro rol enlazado al afiliado no se borra', function () {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani');
        $member->user->assignRole('secretary');

        $this->actingAs(msUser('admin'))->delete("/members/{$member->id}");

        expect(Member::find($member->id))->toBeNull()
            ->and(User::find($member->user_id))->not->toBeNull()
            ->and(Person::find($member->person_id))->toBeNull();
    });

    test('con pagos registrados se rechaza y todo permanece intacto', function () {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani');
        $charge = Charge::create(['name' => 'Cuota mensual', 'amount' => 60]);
        foreach ([1, 2] as $n) {
            Payment::create([
                'member_id' => $member->id, 'charge_id' => $charge->id, 'amount' => 60,
                'payment_method' => 'efectivo', 'date' => "2026-0$n-05", 'status' => 'realizado',
            ]);
        }

        $response = $this->actingAs(msUser('admin'))->delete("/members/{$member->id}");

        $response->assertSessionHasErrors('member');
        expect(session('errors')->first('member'))
            ->toContain('Juan')->toContain('2 pagos registrados')->toContain('inactivo');

        expect(Member::find($member->id))->not->toBeNull()
            ->and(Payment::where('member_id', $member->id)->count())->toBe(2)
            ->and(Vehicle::where('member_id', $member->id)->count())->toBe(1)
            ->and(License::where('license_number', $member->license_id)->exists())->toBeTrue()
            ->and(User::find($member->user_id))->not->toBeNull()
            ->and(Person::find($member->person_id))->not->toBeNull()
            ->and($member->fresh()->status)->toBe('activo');
    });

    test('sin members.delete el acceso es denegado y no se borra nada', function (string $role) {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani');

        $this->actingAs(msUser($role))->delete("/members/{$member->id}")->assertForbidden();

        expect(Member::find($member->id))->not->toBeNull()
            ->and(Vehicle::where('member_id', $member->id)->count())->toBe(1)
            ->and(Person::find($member->person_id))->not->toBeNull();
    })->with(['secretary', 'manager', 'member']);

    test('un invitado es enviado al login', function () {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani');

        $this->delete("/members/{$member->id}")->assertRedirect('/login');
        expect(Member::count())->toBe(1);
    });
});

// ---------------------------------------------------------------------------
// B3) Inactivar
// ---------------------------------------------------------------------------

describe('inactivar afiliados', function () {
    test('quien puede editar afiliados lo marca como inactivo sin borrar nada', function (string $role) {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani');

        $this->actingAs(msUser($role))->patch("/members/{$member->id}/deactivate")->assertSessionHasNoErrors();

        expect($member->fresh()->status)->toBe('inactivo')
            ->and(Vehicle::where('member_id', $member->id)->count())->toBe(1);
    })->with(['admin', 'secretary']);

    test('gerente y afiliado no pueden inactivar', function (string $role) {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani');

        $this->actingAs(msUser($role))->patch("/members/{$member->id}/deactivate")->assertForbidden();

        expect($member->fresh()->status)->toBe('activo');
    })->with(['manager', 'member']);

    test('se puede volver a activar a un afiliado inactivo o suspendido', function (string $from) {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani', $from);

        $this->actingAs(msUser('secretary'))->patch("/members/{$member->id}/activate")->assertSessionHasNoErrors();

        expect($member->fresh()->status)->toBe('activo');
    })->with(['inactivo', 'suspendido']);

    test('gerente y afiliado no pueden activar', function (string $role) {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani', 'inactivo');

        $this->actingAs(msUser($role))->patch("/members/{$member->id}/activate")->assertForbidden();

        expect($member->fresh()->status)->toBe('inactivo');
    })->with(['manager', 'member']);

    test('un afiliado con pagos puede inactivarse aunque no se pueda eliminar', function () {
        $member = msMember('1111111', 'Juan', 'Pérez', 'Mamani');
        $charge = Charge::create(['name' => 'Cuota mensual', 'amount' => 60]);
        Payment::create([
            'member_id' => $member->id, 'charge_id' => $charge->id, 'amount' => 60,
            'payment_method' => 'efectivo', 'date' => '2026-03-05', 'status' => 'pendiente',
        ]);

        $this->actingAs(msUser('secretary'))->patch("/members/{$member->id}/deactivate");

        expect($member->fresh()->status)->toBe('inactivo')
            ->and(Payment::where('member_id', $member->id)->count())->toBe(1);
    });
});
