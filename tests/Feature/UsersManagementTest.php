<?php

use App\Models\AssignmentGeneration;
use App\Models\Minute;
use App\Models\PaymentTransaction;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

require_once __DIR__.'/../Helpers/reports.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    // Sin los usuarios de demostración: cada prueba arma sus propios administradores.
    User::where('email', 'like', '%@sindicato.com')->delete();
}); 

function umUser(string $role, array $attrs = []): User
{
    return User::factory()->create($attrs)->assignRole($role);
}

function umProps($response): array
{
    return $response->viewData('page')['props'];
}

const UM_STRONG = 'Clave-Segura-2026';

function umPayload(array $over = []): array
{
    return $over + ['name' => 'Nuevo Usuario', 'email' => 'nuevo@example.com', 'role' => 'secretary', 'password' => UM_STRONG, 'generate' => false];
}

/** Fila de la tabla sessions (driver "database") de un usuario. */
function umSession(User $user, string $id): void
{
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time()]);
}

// ---------------------------------------------------------------------------
// Parte 1: permisos del Administrador
// ---------------------------------------------------------------------------

describe('permisos del administrador', function () {
    it('el admin NO tiene account.view, assignment.view ni reports.view y SÍ tiene todo lo demás', function () {
        $admin = Role::findByName('admin');
        $names = $admin->permissions->pluck('name');

        expect(RolePermissionSeeder::ADMIN_EXCLUDED)->toBe(['account.view', 'assignment.view', 'reports.view']);

        foreach (RolePermissionSeeder::ADMIN_EXCLUDED as $excluded) {
            expect($names)->not->toContain($excluded);
        }

        // Todo lo demás (también los permisos futuros): users.*, members.*, ..., assignments.view/edit.
        $expected = Permission::whereNotIn('name', RolePermissionSeeder::ADMIN_EXCLUDED)->pluck('name')->sort()->values()->all();
        expect($names->sort()->values()->all())->toBe($expected)
            ->and($names)->toContain(
                'users.view', 'users.create', 'users.edit', 'users.delete',
                'members.view', 'members.create', 'members.edit', 'members.delete',
                'vehicles.view', 'lines.view', 'lines.create', 'stops.view', 'charges.edit', 'payments.create',
                'minutes.view', 'minutes.delete', 'assignments.view', 'assignments.edit'
            );
    });

    it('un permiso nuevo se asigna automáticamente al admin al volver a ejecutar el seeder', function () {
        Permission::create(['name' => 'inventory.view']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed(RolePermissionSeeder::class);

        expect(Role::findByName('admin')->hasPermissionTo('inventory.view'))->toBeTrue()
            ->and(Role::findByName('admin')->hasPermissionTo('reports.view'))->toBeFalse();
    });

    it('el seeder es idempotente y quita permisos excluidos que un admin ya tenía (base existente)', function () {
        $admin = Role::findByName('admin');
        $admin->givePermissionTo(['reports.view', 'account.view', 'assignment.view']);   // estado antiguo
        expect($admin->fresh()->hasPermissionTo('reports.view'))->toBeTrue();

        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $names = Role::findByName('admin')->permissions->pluck('name');
        expect($names)->not->toContain('reports.view')->not->toContain('account.view')->not->toContain('assignment.view')
            ->and(Role::findByName('admin')->permissions()->count())->toBe(Permission::count() - 3);
    });

    it('en producción el seeder sincroniza los roles pero no crea usuarios de demostración', function () {
        User::where('email', 'like', '%@sindicato.com')->delete();
        $this->app->detectEnvironment(fn () => 'production');

        // El comando de despliegue: db:seed --class=RolePermissionSeeder --force
        $this->artisan('db:seed', ['--class' => RolePermissionSeeder::class, '--force' => true])->assertSuccessful();

        expect(User::where('email', 'like', '%@sindicato.com')->count())->toBe(0)
            ->and(Role::findByName('admin')->hasPermissionTo('users.view'))->toBeTrue();
    });

    it('los usuarios demo conservan su rol y contraseña (fuera de producción)', function () {
        $this->seed(RolePermissionSeeder::class);   // vuelve a crear los usuarios demo (no estamos en producción)
        $admin = User::where('email', 'admin@sindicato.com')->first();

        expect($admin->hasRole('admin'))->toBeTrue()
            ->and(Hash::check('admin123', $admin->password))->toBeTrue()
            ->and($admin->active)->toBeTrue()
            ->and($admin->must_change_password)->toBeFalse();
    });

    it('el menú compartido (auth.user.permissions) del admin no incluye las tres; los demás conservan las suyas', function () {
        $perms = fn (string $role) => umProps($this->actingAs(umUser($role))->get('/dashboard'))['auth']['user']['permissions'];

        $admin = $perms('admin');
        expect($admin)->not->toContain('account.view')->not->toContain('assignment.view')->not->toContain('reports.view')
            ->and($admin)->toContain('users.view')->toContain('assignments.edit');

        expect($perms('manager'))->toContain('reports.view')->toContain('minutes.view')
            ->and($perms('secretary'))->toContain('members.create')->not->toContain('users.view')->not->toContain('reports.view')
            ->and($perms('member'))->toContain('account.view')->toContain('assignment.view');
    });

    it('el admin recibe 403 en informes, exportaciones y portal del afiliado; el gerente accede a informes', function () {
        $admin = umUser('admin');

        foreach ([
            '/reports', '/reports/payments/export', '/reports/members/export', '/reports/assignments/export',
            '/my-account', '/my-account/statement', '/my-line',
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertForbidden();
        }

        $this->actingAs(umUser('manager'))->get('/reports')->assertOk();
        $this->actingAs(umUser('member'))->get('/my-account')->assertOk();
    });
});

// ---------------------------------------------------------------------------
// Parte 2: acceso a Usuarios
// ---------------------------------------------------------------------------

describe('acceso a usuarios', function () {
    it('solo el admin entra a /users; los demás reciben 403 y no tienen users.view (enlace del menú)', function (string $role) {
        $user = umUser($role);

        $this->actingAs($user)->get('/users')->assertForbidden();
        $this->actingAs($user)->post('/users', umPayload())->assertForbidden();
        $this->actingAs($user)->put("/users/{$user->id}", ['name' => 'X', 'email' => 'x@example.com', 'role' => 'admin'])->assertForbidden();
        $this->actingAs($user)->post("/users/{$user->id}/reset-password", ['generate' => true])->assertForbidden();
        $this->actingAs($user)->patch("/users/{$user->id}/toggle-active")->assertForbidden();
        $this->actingAs($user)->delete("/users/{$user->id}")->assertForbidden();

        expect(umProps($this->actingAs($user)->get('/dashboard'))['auth']['user']['permissions'])->not->toContain('users.view');
    })->with(['manager', 'secretary', 'member']);

    it('el admin entra y ve el enlace (users.view)', function () {
        $admin = umUser('admin');

        $response = $this->actingAs($admin)->get('/users')->assertOk();

        expect(umProps($response)['auth']['user']['permissions'])->toContain('users.view')
            ->and(umProps($response)['assignableRoles'])->toBe(['admin', 'manager', 'secretary']);
    });

    it('un invitado es redirigido al login', function () {
        $this->get('/users')->assertRedirect('/login');
        $this->post('/users', [])->assertRedirect('/login');
        $this->delete('/users/1')->assertRedirect('/login');
    });

    it('las props de la lista no incluyen contraseñas ni tokens', function () {
        $admin = umUser('admin', ['remember_token' => 'TOKEN-SECRETO-123']);
        umUser('secretary');

        $response = $this->actingAs($admin)->get('/users')->assertOk();
        $json = json_encode(umProps($response)['users']);

        expect($json)->not->toContain('"password"')->not->toContain('remember_token')->not->toContain('TOKEN-SECRETO-123')
            ->and($json)->not->toContain($admin->password)
            ->and(array_keys(umProps($response)['users']['data'][0]))
            ->toBe(['id', 'name', 'email', 'role', 'active', 'must_change_password', 'last_login_at', 'is_member', 'is_self', 'avatar_url'])
            ->and(umProps($response)['initialPassword'])->toBeNull();
    });

    it('busca por nombre o correo y filtra por rol y estado', function () {
        $admin = umUser('admin', ['name' => 'Zeta Admin', 'email' => 'zeta@example.com']);
        umUser('manager', ['name' => 'Ana Gerente', 'email' => 'ana@empresa.com']);
        umUser('secretary', ['name' => 'Beto Secre', 'email' => 'beto@example.com', 'active' => false]);
        umUser('member', ['name' => '100% Afiliado', 'email' => 'afi@example.com']);

        $names = fn (string $q) => collect(umProps($this->actingAs($admin)->get('/users?'.$q))['users']['data'])->pluck('name')->all();

        expect($names('q=ana'))->toBe(['Ana Gerente'])
            ->and($names('q=EMPRESA.COM'))->toBe(['Ana Gerente'])
            ->and($names('role=secretary'))->toBe(['Beto Secre'])
            ->and($names('role=member'))->toBe(['100% Afiliado'])
            ->and($names('status=inactivo'))->toBe(['Beto Secre'])
            ->and(count($names('status=activo')))->toBeGreaterThanOrEqual(3)
            ->and($names('q='.urlencode('%')))->toBe(['100% Afiliado'])
            ->and($names('q=zzz'))->toBe([]);

        $this->actingAs($admin)->get('/users?role=jefe')->assertSessionHasErrors('role');
        $this->actingAs($admin)->get('/users?status=raro')->assertSessionHasErrors('status');
    });

    it('pagina de 15 conservando los filtros', function () {
        $admin = umUser('admin');
        foreach (range(1, 20) as $i) {
            umUser('secretary', ['name' => "Secretario $i"]);
        }

        $props = umProps($this->actingAs($admin)->get('/users?role=secretary'));

        expect($props['users']['data'])->toHaveCount(15)->and($props['users']['total'])->toBe(20)
            ->and($props['users']['next_page_url'])->toContain('role=secretary');
    });
});

// ---------------------------------------------------------------------------
// Crear
// ---------------------------------------------------------------------------

describe('crear usuario', function () {
    it('crea con cada rol permitido, contraseña con hash y cambio obligatorio', function (string $role) {
        $admin = umUser('admin');

        $this->actingAs($admin)->post('/users', umPayload(['role' => $role, 'email' => "$role@example.com"]))
            ->assertRedirect(route('users.index'))->assertSessionHasNoErrors();

        $user = User::where('email', "$role@example.com")->first();
        expect($user->hasRole($role))->toBeTrue()
            ->and($user->active)->toBeTrue()
            ->and($user->must_change_password)->toBeTrue()
            ->and($user->password)->not->toBe(UM_STRONG)               // nunca en claro
            ->and(Hash::check(UM_STRONG, $user->password))->toBeTrue();
        expect(session('initial_password'))->toBeNull();   // la escribió el admin: no se vuelve a mostrar
    })->with(['admin', 'manager', 'secretary']);

    it('rechaza el rol de afiliado, un correo duplicado y contraseñas débiles', function (array $over, string $field) {
        $admin = umUser('admin');
        umUser('secretary', ['email' => 'repetido@example.com']);

        $this->actingAs($admin)->post('/users', umPayload($over))->assertSessionHasErrors($field);

        expect(User::where('email', 'nuevo@example.com')->exists())->toBeFalse();
    })->with([
        'rol afiliado' => [['role' => 'member'], 'role'],
        'rol inexistente' => [['role' => 'dios'], 'role'],
        'correo duplicado' => [['email' => 'REPETIDO@example.com'], 'email'],
        'correo inválido' => [['email' => 'no-es-correo'], 'email'],
        'contraseña corta' => [['password' => 'Abc123xyz'], 'password'],
        'sin números' => [['password' => 'SoloLetrasAqui'], 'password'],
        'sin letras' => [['password' => '12345678901234'], 'password'],
        'sin contraseña y sin generar' => [['password' => ''], 'password'],
        'sin nombre' => [['name' => ''], 'name'],
    ]);

    it('el rol afiliado se rechaza con un mensaje en español', function () {
        $this->actingAs(umUser('admin'))->post('/users', umPayload(['role' => 'member']))
            ->assertSessionHasErrors(['role' => 'El rol debe ser administrador, gerente o secretario (el rol de afiliado se asigna al registrar un afiliado).']);
    });

    it('la contraseña generada cumple la política, se muestra UNA sola vez y no se guarda en claro ni en logs', function () {
        Log::spy();
        $admin = umUser('admin');

        $this->actingAs($admin)->post('/users', umPayload(['generate' => true, 'password' => '']))->assertSessionHasNoErrors();

        $shown = session('initial_password');
        expect($shown)->toHaveKeys(['name', 'email', 'password']);
        $password = $shown['password'];

        expect(strlen($password))->toBeGreaterThanOrEqual(10)
            ->and($password)->toMatch('/[A-Za-z]/')->toMatch('/\d/');

        $user = User::where('email', 'nuevo@example.com')->first();
        expect($user->password)->not->toBe($password)->and(Hash::check($password, $user->password))->toBeTrue()
            ->and($user->must_change_password)->toBeTrue();
        $this->assertDatabaseMissing('users', ['password' => $password]);

        // Se muestra al volver a la lista, una sola vez.
        $first = $this->actingAs($admin)->get('/users')->assertOk();
        expect(umProps($first)['initialPassword'])->toBe($shown);

        $second = $this->actingAs($admin)->get('/users')->assertOk();
        expect(umProps($second)['initialPassword'])->toBeNull();

        // El log no contiene la contraseña.
        Log::shouldHaveReceived('info')->withArgs(function ($message, $context = []) use ($password) {
            return ! str_contains($message.json_encode($context), $password);
        })->atLeast()->once();
        Log::shouldNotHaveReceived('info', fn ($message, $context = []) => str_contains($message.json_encode($context), $password));
    });

    it('las contraseñas generadas son distintas y siempre válidas', function () {
        $passwords = collect(range(1, 30))->map(fn () => \App\Http\Controllers\UserController::generatePassword());

        expect($passwords->unique())->toHaveCount(30)
            ->and($passwords->every(fn ($p) => strlen($p) >= 10 && preg_match('/[A-Za-z]/', $p) && preg_match('/\d/', $p)))->toBeTrue();
    });

    it('registra en el log quién creó a quién (sin contraseñas)', function () {
        Log::spy();
        $admin = umUser('admin');

        $this->actingAs($admin)->post('/users', umPayload());

        Log::shouldHaveReceived('info')->withArgs(function ($message, $context = []) use ($admin) {
            return $message === 'Usuarios: Usuario creado'
                && $context['actor_id'] === $admin->id && $context['target_email'] === 'nuevo@example.com' && $context['role'] === 'secretary'
                && ! str_contains(json_encode($context), UM_STRONG);
        })->once();
    });

    it('los usuarios creados por el formulario de afiliados quedan activos y sin cambio obligatorio', function () {
        $secretary = umUser('secretary');

        $this->actingAs($secretary)->post('/members', [
            'ci' => '7000001', 'name' => 'Ana', 'first_surname' => 'Pérez', 'second_surname' => 'Ñato', 'phone' => '70000001',
            'email' => 'ana.afiliada@example.com', 'birth_date' => '1990-01-01', 'affiliation_date' => '2020-01-01', 'status' => 'activo',
        ])->assertSessionHasNoErrors();

        $user = User::where('email', 'ana.afiliada@example.com')->first();
        expect($user->active)->toBeTrue()->and($user->hasRole('member'))->toBeTrue();
    });
});

// ---------------------------------------------------------------------------
// Editar
// ---------------------------------------------------------------------------

describe('editar usuario', function () {
    it('cambia nombre, correo y rol, y lo registra en el log', function () {
        Log::spy();
        $admin = umUser('admin');
        $user = umUser('secretary', ['name' => 'Viejo', 'email' => 'viejo@example.com']);

        $this->actingAs($admin)->put("/users/{$user->id}", ['name' => 'Nuevo Nombre', 'email' => 'NUEVO@example.com', 'role' => 'manager'])
            ->assertRedirect(route('users.index'))->assertSessionHasNoErrors();

        $user->refresh();
        expect($user->name)->toBe('Nuevo Nombre')->and($user->email)->toBe('nuevo@example.com')
            ->and($user->hasRole('manager'))->toBeTrue()->and($user->hasRole('secretary'))->toBeFalse();

        Log::shouldHaveReceived('info')->withArgs(fn ($m, $c = []) => $m === 'Usuarios: Rol de usuario cambiado' && $c['rol_anterior'] === 'secretary' && $c['rol_nuevo'] === 'manager')->once();
        Log::shouldHaveReceived('info')->withArgs(fn ($m) => $m === 'Usuarios: Usuario editado')->once();
    });

    it('rechaza un correo ya usado por otro y acepta conservar el propio', function () {
        $admin = umUser('admin');
        $a = umUser('secretary', ['email' => 'a@example.com']);
        umUser('manager', ['email' => 'b@example.com']);

        $this->actingAs($admin)->put("/users/{$a->id}", ['name' => 'A', 'email' => 'b@example.com', 'role' => 'secretary'])->assertSessionHasErrors('email');
        $this->actingAs($admin)->put("/users/{$a->id}", ['name' => 'A2', 'email' => 'a@example.com', 'role' => 'secretary'])->assertSessionHasNoErrors();
        expect($a->fresh()->name)->toBe('A2');
    });

    it('no permite asignar el rol de afiliado ni uno inexistente', function () {
        $admin = umUser('admin');
        $user = umUser('secretary');

        $this->actingAs($admin)->put("/users/{$user->id}", ['name' => 'X', 'email' => 'x@example.com', 'role' => 'member'])->assertSessionHasErrors('role');
        expect($user->fresh()->hasRole('secretary'))->toBeTrue();
    });

    it('un usuario afiliado solo cambia el correo: no su rol ni su nombre, que sigue el de su registro de persona', function () {
        $admin = umUser('admin');
        $member = rpMember('7100001', 'Rosa', 'Quispe', 'Mamani');   // usuario con rol "member"
        $user = $member->user->assignRole('member');
        $user->forceFill(['name' => 'Otro nombre'])->save();

        // No puede cambiar de rol.
        $this->actingAs($admin)->put("/users/{$user->id}", ['name' => 'X', 'email' => 'rosa.nueva@example.com', 'role' => 'admin'])
            ->assertSessionHasErrors(['role' => 'El rol de un afiliado no se puede cambiar.']);
        expect($user->fresh()->hasRole('member'))->toBeTrue()->and($user->fresh()->hasRole('admin'))->toBeFalse();

        // Sin rol en la petición: cambia el correo; el nombre se toma del registro de persona.
        $this->actingAs($admin)->put("/users/{$user->id}", ['name' => 'Nombre libre', 'email' => 'rosa.nueva@example.com'])->assertSessionHasNoErrors();

        $user->refresh();
        expect($user->email)->toBe('rosa.nueva@example.com')
            ->and($user->name)->toBe('Rosa Quispe')       // "nombres + apellido paterno"
            ->and($user->hasRole('member'))->toBeTrue();
    });

    it('nadie puede quitarse su propio rol de administrador ni degradar al último admin activo', function () {
        $admin = umUser('admin', ['email' => 'yo@example.com']);
        $other = umUser('admin');

        // A sí mismo (hay otro admin): no.
        $this->actingAs($admin)->put("/users/{$admin->id}", ['name' => 'Yo', 'email' => 'yo@example.com', 'role' => 'manager'])
            ->assertSessionHasErrors(['role' => 'No puedes quitarte tu propio rol de administrador.']);
        expect($admin->fresh()->hasRole('admin'))->toBeTrue();

        // A otro admin: se puede mientras quede otro activo...
        $this->actingAs($admin)->put("/users/{$other->id}", ['name' => 'Otro', 'email' => $other->email, 'role' => 'manager'])->assertSessionHasNoErrors();
        expect($other->fresh()->hasRole('manager'))->toBeTrue();

        // ...pero no al último: un usuario con users.edit intenta degradar al único admin.
        $editor = umUser('secretary')->givePermissionTo('users.edit');
        $this->actingAs($editor)->put("/users/{$admin->id}", ['name' => 'Yo', 'email' => 'yo@example.com', 'role' => 'secretary'])
            ->assertSessionHasErrors(['role' => 'No se puede dejar el sistema sin un administrador activo.']);
        expect($admin->fresh()->hasRole('admin'))->toBeTrue();
    });
});

// ---------------------------------------------------------------------------
// Restablecer contraseña
// ---------------------------------------------------------------------------

describe('restablecer contraseña', function () {
    it('con contraseña escrita: invalida sesiones, rota el token y exige el cambio', function () {
        config(['session.driver' => 'database']);
        $admin = umUser('admin');
        $user = umUser('secretary', ['remember_token' => 'viejo-token']);
        umSession($user, 'sesion-1');
        umSession($user, 'sesion-2');
        umSession($admin, 'sesion-admin');
        $user->update(['must_change_password' => false]);

        $this->actingAs($admin)->post("/users/{$user->id}/reset-password", ['generate' => false, 'password' => 'Otra-Clave-2026'])
            ->assertRedirect(route('users.index'))->assertSessionHasNoErrors();

        $user->refresh();
        expect(Hash::check('Otra-Clave-2026', $user->password))->toBeTrue()
            ->and($user->must_change_password)->toBeTrue()
            ->and($user->remember_token)->not->toBe('viejo-token');
        expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
            ->and(DB::table('sessions')->where('id', 'sesion-admin')->exists())->toBeTrue();   // las de otros no se tocan
        expect(session('initial_password'))->toBeNull();
    });

    it('generada: cumple la política y se muestra una sola vez', function () {
        $admin = umUser('admin');
        $user = umUser('manager');

        $this->actingAs($admin)->post("/users/{$user->id}/reset-password", ['generate' => true])->assertSessionHasNoErrors();

        $shown = session('initial_password');
        expect($shown['email'])->toBe($user->email)
            ->and(Hash::check($shown['password'], $user->fresh()->password))->toBeTrue();

        expect(umProps($this->actingAs($admin)->get('/users'))['initialPassword']['password'])->toBe($shown['password'])
            ->and(umProps($this->actingAs($admin)->get('/users'))['initialPassword'])->toBeNull();
    });

    it('funciona con un afiliado y rechaza contraseñas débiles', function () {
        $admin = umUser('admin');
        $member = umUser('member');

        $this->actingAs($admin)->post("/users/{$member->id}/reset-password", ['generate' => false, 'password' => 'corta1'])->assertSessionHasErrors('password');
        $this->actingAs($admin)->post("/users/{$member->id}/reset-password", ['generate' => false, 'password' => ''])->assertSessionHasErrors('password');
        expect($member->fresh()->must_change_password)->toBeFalse();

        $this->actingAs($admin)->post("/users/{$member->id}/reset-password", ['generate' => true])->assertSessionHasNoErrors();
        expect($member->fresh()->must_change_password)->toBeTrue();
    });

    it('registra en el log quién restableció la contraseña de quién (sin contraseñas)', function () {
        Log::spy();
        $admin = umUser('admin');
        $user = umUser('manager');

        $this->actingAs($admin)->post("/users/{$user->id}/reset-password", ['generate' => false, 'password' => 'Otra-Clave-2026']);

        Log::shouldHaveReceived('info')->withArgs(fn ($m, $c = []) => $m === 'Usuarios: Contraseña restablecida' && $c['target_id'] === $user->id && ! str_contains(json_encode($c), 'Otra-Clave'))->once();
    });
});

// ---------------------------------------------------------------------------
// Activar / desactivar y sesiones
// ---------------------------------------------------------------------------

describe('activar y desactivar', function () {
    it('desactivar y activar, cerrando las sesiones del desactivado', function () {
        config(['session.driver' => 'database']);
        Log::spy();
        $admin = umUser('admin');
        $user = umUser('secretary');
        umSession($user, 'sesion-u');

        $this->actingAs($admin)->patch("/users/{$user->id}/toggle-active")->assertSessionHasNoErrors();
        expect($user->fresh()->active)->toBeFalse()->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);

        $this->actingAs($admin)->patch("/users/{$user->id}/toggle-active")->assertSessionHasNoErrors();
        expect($user->fresh()->active)->toBeTrue();

        Log::shouldHaveReceived('info')->withArgs(fn ($m) => $m === 'Usuarios: Usuario desactivado')->once();
        Log::shouldHaveReceived('info')->withArgs(fn ($m) => $m === 'Usuarios: Usuario activado')->once();
    });

    it('desactivar un usuario afiliado NO cambia el estado del afiliado', function () {
        $admin = umUser('admin');
        $member = rpMember('7200001', 'Pedro', 'Rojas', 'Soto', 'activo');
        $member->user->assignRole('member');

        $this->actingAs($admin)->patch("/users/{$member->user->id}/toggle-active");

        expect($member->user->fresh()->active)->toBeFalse()->and($member->fresh()->status)->toBe('activo');
    });

    it('un usuario inactivo no puede iniciar sesión (mensaje en español) y uno activo sí, registrando su último ingreso', function () {
        $inactive = umUser('secretary', ['email' => 'inactivo@example.com', 'active' => false]);
        $active = umUser('secretary', ['email' => 'activo@example.com']);

        $this->post('/login', ['email' => 'inactivo@example.com', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Tu cuenta está desactivada. Contacta al administrador.']);
        $this->assertGuest();

        // Con la contraseña incorrecta no se revela el estado de la cuenta.
        $this->post('/login', ['email' => 'inactivo@example.com', 'password' => 'mala'])
            ->assertSessionHasErrors('email');
        expect(session('errors')->first('email'))->not->toContain('desactivada');

        expect($active->last_login_at)->toBeNull();
        $this->post('/login', ['email' => 'activo@example.com', 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($active);
        expect($active->fresh()->last_login_at)->not->toBeNull();
    });

    it('un usuario con sesión abierta es desconectado en su siguiente solicitud al desactivarlo', function () {
        $user = umUser('secretary');
        $this->actingAs($user)->get('/dashboard')->assertOk();

        $user->forceFill(['active' => false])->save();

        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    });

    it('un usuario desactivado recibe un 403 JSON en las peticiones XHR', function () {
        $user = umUser('secretary', ['active' => false]);

        $this->actingAs($user)->getJson('/dashboard')->assertForbidden()
            ->assertJsonPath('message', 'Tu cuenta está desactivada. Contacta al administrador.');
    });

    it('nadie puede desactivarse a sí mismo ni desactivar al último admin activo', function () {
        $admin = umUser('admin');
        $other = umUser('admin');

        $this->actingAs($admin)->patch("/users/{$admin->id}/toggle-active")
            ->assertSessionHasErrors(['user' => 'No puedes desactivar tu propia cuenta.']);
        expect($admin->fresh()->active)->toBeTrue();

        $this->actingAs($admin)->patch("/users/{$other->id}/toggle-active")->assertSessionHasNoErrors();   // queda otro activo
        expect($other->fresh()->active)->toBeFalse();

        // Ahora $admin es el único admin activo: un editor no puede desactivarlo.
        $editor = umUser('secretary')->givePermissionTo('users.edit');
        $this->actingAs($editor)->patch("/users/{$admin->id}/toggle-active")
            ->assertSessionHasErrors(['user' => 'No se puede dejar el sistema sin un administrador activo.']);
        expect($admin->fresh()->active)->toBeTrue();
    });
});

// ---------------------------------------------------------------------------
// Cambio obligatorio de contraseña
// ---------------------------------------------------------------------------

describe('cambio obligatorio de contraseña', function () {
    it('con contraseña temporal solo se puede ir al perfil, cambiar la contraseña y cerrar sesión', function () {
        $user = umUser('secretary', ['must_change_password' => true]);

        foreach (['/dashboard', '/members', '/users', '/reports', '/my-line'] as $url) {
            $this->actingAs($user)->get($url)->assertRedirect(route('profile.edit'));
        }
        $this->actingAs($user)->getJson('/members')->assertForbidden();

        $profile = $this->actingAs($user)->get('/profile')->assertOk();
        expect(umProps($profile)['mustChangePassword'])->toBeTrue();

        $this->actingAs($user)->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    });

    it('al cambiarla con una política fuerte y distinta, must_change_password pasa a false', function () {
        $user = umUser('secretary', ['must_change_password' => true, 'password' => Hash::make('Temporal-2026-x')]);

        // Débil, igual a la temporal o sin confirmar: se rechaza.
        $this->actingAs($user)->put('/password', ['current_password' => 'Temporal-2026-x', 'password' => 'corta1', 'password_confirmation' => 'corta1'])->assertSessionHasErrors('password');
        $this->actingAs($user)->put('/password', ['current_password' => 'Temporal-2026-x', 'password' => 'SoloLetrasLargas', 'password_confirmation' => 'SoloLetrasLargas'])->assertSessionHasErrors('password');
        $this->actingAs($user)->put('/password', ['current_password' => 'Temporal-2026-x', 'password' => 'Temporal-2026-x', 'password_confirmation' => 'Temporal-2026-x'])
            ->assertSessionHasErrors(['password' => 'La nueva contraseña debe ser distinta de la contraseña temporal.']);
        expect($user->fresh()->must_change_password)->toBeTrue();

        $this->actingAs($user)->put('/password', ['current_password' => 'Temporal-2026-x', 'password' => 'Nueva-Clave-2027', 'password_confirmation' => 'Nueva-Clave-2027'])
            ->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $user->refresh();
        expect($user->must_change_password)->toBeFalse()->and(Hash::check('Nueva-Clave-2027', $user->password))->toBeTrue();

        // Ya puede usar el resto de la aplicación.
        $this->actingAs($user)->get('/members')->assertOk();
    });

    it('sin contraseña temporal el cambio de contraseña normal no cambia (política por defecto)', function () {
        $user = umUser('secretary');

        $this->actingAs($user)->put('/password', ['current_password' => 'password', 'password' => 'new-password', 'password_confirmation' => 'new-password'])
            ->assertSessionHasNoErrors();
        expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
    });

    it('"Olvidé mi contraseña" también limpia el cambio obligatorio', function () {
        $user = umUser('secretary', ['must_change_password' => true]);
        $token = Password::broker()->createToken($user);

        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'Clave-Nueva-2026', 'password_confirmation' => 'Clave-Nueva-2026',
        ])->assertSessionHasNoErrors();

        expect($user->fresh()->must_change_password)->toBeFalse()->and(Hash::check('Clave-Nueva-2026', $user->fresh()->password))->toBeTrue();
    });
});

// ---------------------------------------------------------------------------
// Eliminar
// ---------------------------------------------------------------------------

describe('eliminar usuario', function () {
    it('elimina a un usuario sin afiliado ni actividad, cerrando sus sesiones, y lo registra en el log', function () {
        config(['session.driver' => 'database']);
        Log::spy();
        $admin = umUser('admin');
        $user = umUser('secretary', ['email' => 'borrar@example.com']);
        umSession($user, 'sesion-borrar');

        $this->actingAs($admin)->delete("/users/{$user->id}")->assertRedirect(route('users.index'))->assertSessionHasNoErrors();

        expect(User::where('email', 'borrar@example.com')->exists())->toBeFalse()
            ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
            ->and(DB::table('model_has_roles')->where('model_id', $user->id)->count())->toBe(0);
        Log::shouldHaveReceived('info')->withArgs(fn ($m, $c = []) => $m === 'Usuarios: usuario eliminado' && $c['target_email'] === 'borrar@example.com')->once();
    });

    it('no elimina a un usuario con actividad registrada', function (Closure $activity) {
        $admin = umUser('admin');
        $user = umUser('secretary');
        $activity($user);

        $this->actingAs($admin)->delete("/users/{$user->id}")
            ->assertSessionHasErrors(['user' => 'Tiene actividad registrada: desactívalo en lugar de eliminarlo']);

        expect(User::find($user->id))->not->toBeNull();
    })->with([
        'pagos registrados' => [function (User $user) {
            $d = rpDataset();
            PaymentTransaction::query()->first()->update(['registered_by' => $user->id]);
        }],
        'asignaciones generadas' => [fn (User $user) => AssignmentGeneration::create(['date' => today(), 'user_id' => $user->id, 'type' => 'regeneracion', 'assigned_count' => 0])],
        'actas' => [fn (User $user) => Minute::create(['date' => today(), 'type' => 'ordinaria', 'title' => 'Acta', 'file_path' => 'minutes/x.pdf', 'file_name' => 'x.pdf', 'file_format' => 'pdf', 'file_size' => 1, 'user_id' => $user->id])],
    ]);

    it('no elimina a un usuario asociado a un afiliado', function () {
        $admin = umUser('admin');
        $member = rpMember('7300001', 'Luz', 'Vega', 'Cruz');

        $this->actingAs($admin)->delete("/users/{$member->user->id}")
            ->assertSessionHasErrors(['user' => 'Está asociado a un afiliado: desactívalo en lugar de eliminarlo']);

        expect(User::find($member->user->id))->not->toBeNull()->and($member->fresh())->not->toBeNull();
    });

    it('nadie puede eliminarse a sí mismo ni eliminar al último admin activo', function () {
        $admin = umUser('admin');

        $this->actingAs($admin)->delete("/users/{$admin->id}")->assertSessionHasErrors(['user' => 'No puedes eliminar tu propia cuenta desde aquí.']);
        expect(User::find($admin->id))->not->toBeNull();

        $editor = umUser('secretary')->givePermissionTo('users.delete');
        $this->actingAs($editor)->delete("/users/{$admin->id}")->assertSessionHasErrors(['user' => 'No se puede dejar el sistema sin un administrador activo.']);
        expect(User::find($admin->id))->not->toBeNull();
    });

    it('el borrado de cuenta desde el perfil respeta las mismas protecciones', function () {
        // Último admin: no puede eliminar su propia cuenta desde el perfil.
        $admin = umUser('admin');
        $this->actingAs($admin)->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrors(['password' => 'No se puede dejar el sistema sin un administrador activo.']);
        expect(User::find($admin->id))->not->toBeNull();

        // Un afiliado tampoco.
        $member = rpMember('7400001', 'Eva', 'Soto', 'Lara');
        $this->actingAs($member->user)->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrors(['password' => 'Está asociado a un afiliado: desactívalo en lugar de eliminarlo']);

        // Un usuario sin afiliado ni actividad sí puede (flujo original).
        $free = umUser('secretary');
        $this->actingAs($free)->delete('/profile', ['password' => 'password'])->assertRedirect('/');
        expect(User::find($free->id))->toBeNull();
    });
});
