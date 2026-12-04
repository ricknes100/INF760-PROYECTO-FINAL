<?php

use App\Models\Charge;
use App\Models\License;
use App\Models\Line;
use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Person;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

/** Crea un usuario con el rol dado (sin tocar los usuarios de demostración). */
function userWithRole(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

/** Crea un afiliado completo (persona + licencia + usuario con rol member). */
function makeMember(string $ci = '1234567'): Member
{
    $person = Person::create([
        'ci' => $ci, 'name' => 'Juan', 'first_surname' => 'Perez',
        'second_surname' => 'Lopez', 'phone' => '70000000',
    ]);
    $license = License::create([
        'license_number' => "LIC-$ci", 'expiration_date' => now()->addYear()->toDateString(),
    ]);

    return Member::create([
        'person_id' => $person->ci,
        'user_id' => userWithRole('member')->id,
        'license_id' => $license->license_number,
        'birth_date' => '1990-01-01',
        'affiliation_date' => '2020-01-01',
        'status' => 'activo',
    ]);
}

// ---------------------------------------------------------------------------
// Registro y acceso general
// ---------------------------------------------------------------------------

test('/register está deshabilitado', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'X', 'email' => 'x@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertNotFound();
    $this->assertGuest();
});

test('un invitado es enviado al login en las rutas protegidas', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with(['/members', '/lines', '/stops', '/segments', '/segments/lookup', '/charges', '/my-account', '/my-line']);

// ---------------------------------------------------------------------------
// Matriz de acceso por rol: GET de listados (true = permitido)
// ---------------------------------------------------------------------------

test('acceso a listados según el rol', function (string $role, string $url, bool $allowed) {
    $response = $this->actingAs(userWithRole($role))->get($url);

    $allowed ? $response->assertOk() : $response->assertForbidden();
})->with(function () {
    $matrix = [
        //            members lines  stops  charges my-account my-line segments
        // El gerente (Directiva) solo tiene Principal, actas e informes; el secretario ve paradas en solo lectura.
        'admin'     => [true,  true,  true,  true,  false, false, true],
        'manager'   => [false, false, false, false, false, false, false],
        'secretary' => [true,  true,  true,  true,  false, false, true],
        'member'    => [false, false, false, false, true,  true,  false],
    ];
    $urls = ['/members', '/lines', '/stops', '/charges', '/my-account', '/my-line', '/segments'];

    foreach ($matrix as $role => $flags) {
        foreach ($urls as $i => $url) {
            // el admin NO tiene los permisos del portal del afiliado (account.view, assignment.view)
            $allowed = $flags[$i];
            yield "$role $url" => [$role, $url, $allowed];
        }
    }
});

// ---------------------------------------------------------------------------
// Acciones de escritura: cada ruta exige el permiso de su acción
// ---------------------------------------------------------------------------

test('acciones de escritura según el rol', function (string $role, string $method, string $url, bool $allowed) {
    $member = makeMember('999');
    $charge = Charge::create(['name' => 'Cuota', 'description' => null, 'amount' => 50]);

    $url = str_replace(['{member}', '{charge}'], [$member->id, $charge->id], $url);

    $response = $this->actingAs(userWithRole($role))->{$method}($url, []);

    // Autorizado => llega al controlador (validación 302/422 o éxito); nunca 403.
    $allowed ? expect($response->status())->not->toBe(403) : $response->assertForbidden();
})->with(function () {
    $writes = [
        // [método, url, admin, manager, secretary, member]
        ['post',   '/members',                   true, false, true,  false],
        ['put',    '/members/{member}',          true, false, true,  false],
        ['delete', '/members/{member}',          true, false, false, false],
        ['post',   '/members/{member}/vehicles', true, false, true,  false],
        ['post',   '/charges',                   true, false, true,  false],
        ['put',    '/charges/{charge}',          true, false, true,  false],
        ['get',    '/charges/{charge}/payments', true, false, true,  false],
        ['post',   '/lines',                     true, false, false, false],
        ['post',   '/stops',                     true, false, false, false],
        ['post',   '/segments',                  true, false, false, false],
    ];
    $roles = ['admin', 'manager', 'secretary', 'member'];

    foreach ($writes as [$method, $url, $a, $m, $s, $f]) {
        foreach ($roles as $i => $role) {
            yield "$role $method $url" => [$role, $method, $url, [$a, $m, $s, $f][$i]];
        }
    }
});

test('un afiliado no puede crear cobros ni ver /members', function () {
    $user = makeMember('555')->user;

    $this->actingAs($user)->post('/charges', ['name' => 'X', 'amount' => 10])->assertForbidden();
    $this->actingAs($user)->get('/members')->assertForbidden();
    expect(Charge::count())->toBe(0);
});

test('el gerente no edita cuotas ni afiliados', function () {
    $manager = userWithRole('manager');
    $member = makeMember('777');
    $charge = Charge::create(['name' => 'Cuota', 'description' => null, 'amount' => 50]);

    $this->actingAs($manager)->put("/charges/{$charge->id}", ['name' => 'N', 'amount' => 99])->assertForbidden();
    $this->actingAs($manager)->put("/members/{$member->id}", ['phone' => '1', 'email' => 'a@b.com'])->assertForbidden();

    expect($charge->fresh()->amount)->toEqual('50.00');
});

// ---------------------------------------------------------------------------
// Permisos compartidos con el frontend (el menú se filtra con ellos)
// ---------------------------------------------------------------------------

test('el menú recibe solo los permisos que cada rol puede usar', function (string $role, array $has, array $lacks) {
    $this->actingAs(userWithRole($role))
        ->get('/dashboard')
        ->assertInertia(function (Assert $page) use ($has, $lacks) {
            $permissions = $page->toArray()['props']['auth']['user']['permissions'];
            foreach ($has as $permission) {
                expect($permissions)->toContain($permission);
            }
            foreach ($lacks as $permission) {
                expect($permissions)->not->toContain($permission);
            }
        });
})->with([
    'manager'   => ['manager', ['minutes.view', 'minutes.create', 'minutes.edit', 'minutes.delete', 'reports.view'],
                    ['payments.view', 'stops.view', 'lines.view', 'members.view', 'charges.view', 'assignments.view', 'users.view', 'segments.view']],
    'secretary' => ['secretary', ['members.edit', 'vehicles.create', 'charges.create', 'payments.create', 'lines.view', 'stops.view', 'segments.view'],
                    ['segments.create', 'segments.edit', 'segments.delete', 'lines.create', 'stops.create', 'stops.edit', 'minutes.view', 'users.view']],
    'member'    => ['member', ['account.view', 'assignment.view'],
                    ['members.view', 'lines.view', 'charges.view', 'payments.view', 'segments.view']],
]);

// ---------------------------------------------------------------------------
// Gerente: solo Principal, Actas e Informes
// ---------------------------------------------------------------------------

test('los permisos del gerente son exactamente actas e informes', function () {
    expect(\Spatie\Permission\Models\Role::findByName('manager')->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['minutes.create', 'minutes.delete', 'minutes.edit', 'minutes.view', 'reports.view']);
});

test('el gerente accede a Principal, perfil, actas, informes y exportaciones', function (string $url) {
    $this->actingAs(userWithRole('manager'))->get($url)->assertOk();
})->with([
    '/dashboard', '/profile', '/minutes', '/reports',
    '/reports/payments/export', '/reports/members/export', '/reports/assignments/export',
]);

test('el gerente recibe 403 en todo lo demás, también en rutas con solo sesión', function () {
    $member = makeMember('888');
    $charge = Charge::create(['name' => 'Cuota', 'description' => null, 'amount' => 50]);
    $payment = Payment::create([
        'member_id' => $member->id, 'charge_id' => $charge->id, 'amount' => 50,
        'payment_method' => 'efectivo', 'date' => now()->toDateString(), 'status' => 'pendiente',
    ]);
    $transaction = PaymentTransaction::create([
        'receipt_number' => 'R-000001', 'payment_id' => $payment->id, 'amount' => 10,
        'method' => 'efectivo', 'date' => now()->toDateString(), 'registered_by' => userWithRole('secretary')->id,
    ]);
    $document = $member->documents()->create([
        'type' => 'carnet', 'name' => 'ci.pdf', 'path' => 'x/ci.pdf', 'format' => 'pdf', 'size' => 1,
    ]);
    $line = Line::create(['name' => 'A', 'direction' => 'ida', 'color' => '000', 'active' => true]);
    $manager = userWithRole('manager');

    foreach ([
        '/members', '/lines', '/stops', '/segments', '/segments/lookup', '/charges', '/assignments', '/users', '/my-account', '/my-line',
        "/lines/{$line->id}/report",
        "/members/{$member->id}/statement",
        "/members/{$member->id}/photo",
        "/payment-transactions/{$transaction->id}/receipt",
        "/documents/{$document->id}",
        "/documents/{$document->id}/download",
        "/charges/{$charge->id}/payments",
        "/payments/{$payment->id}/transactions",
    ] as $url) {
        expect($this->actingAs($manager)->get($url)->status())->toBe(403, $url);
    }
});

// ---------------------------------------------------------------------------
// El afiliado solo ve lo suyo
// ---------------------------------------------------------------------------

test('el afiliado solo ve sus propios pagos', function () {
    $mine = makeMember('111');
    $other = makeMember('222');
    $charge = Charge::create(['name' => 'Cuota mayo', 'description' => null, 'amount' => 30]);

    foreach ([$mine, $other] as $m) {
        Payment::create([
            'member_id' => $m->id, 'charge_id' => $charge->id, 'amount' => 30,
            'payment_method' => 'efectivo', 'date' => now()->toDateString(), 'status' => 'pendiente',
        ]);
    }

    $this->actingAs($mine->user)->get('/my-account')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Portal/Account')
            ->has('items', 1)
            ->where('items.0.concept', 'Cuota mayo')
            ->where('totals.balance', 30)
            ->where('totals.paid', 0)
        );
});

test('el afiliado no puede consultar los pagos de un cobro', function () {
    $member = makeMember('333');
    $charge = Charge::create(['name' => 'Cuota', 'description' => null, 'amount' => 30]);

    $this->actingAs($member->user)->get("/charges/{$charge->id}/payments")->assertForbidden();
});

test('el afiliado solo ve su línea asignada de hoy', function () {
    $mine = makeMember('444');
    $other = makeMember('555');
    $myLine = Line::create(['name' => 'Línea A', 'direction' => 'ida', 'color' => 'fff', 'active' => true]);
    $otherLine = Line::create(['name' => 'Línea B', 'direction' => 'ida', 'color' => '000', 'active' => true]);

    $mine->lines()->attach($myLine->id, ['date' => now()->toDateString(), 'status' => 'aprobado']);
    $other->lines()->attach($otherLine->id, ['date' => now()->toDateString(), 'status' => 'aprobado']);

    $this->actingAs($mine->user)->get('/my-line')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Portal/Line')
            ->where('line.label', 'Línea A')
        );
});

test('el afiliado sin asignación ve la línea vacía', function () {
    $this->actingAs(makeMember('666')->user)->get('/my-line')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('line', null));
});

// ---------------------------------------------------------------------------
// Seeder
// ---------------------------------------------------------------------------

test('el seeder es idempotente y define los 4 roles', function () {
    $this->seed(RolePermissionSeeder::class);

    expect(\Spatie\Permission\Models\Role::pluck('name')->sort()->values()->all())
        ->toBe(['admin', 'manager', 'member', 'secretary']);
});
