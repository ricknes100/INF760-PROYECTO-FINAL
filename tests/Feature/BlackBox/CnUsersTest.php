<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;

require_once __DIR__.'/../../Helpers/blackbox.php';

beforeEach(function () {
    cnSetup();
    $this->admin = cnUser('admin');
});

const CN_USERS = 'Usuarios';

function cnUserPayload(array $over = []): array
{
    return $over + ['name' => 'Nuevo Usuario', 'email' => 'nuevo@e2e.test', 'role' => 'secretary', 'password' => 'Clave-Segura-2026', 'generate' => false];
}

dataset('cn_user_password', [
    'CN-12 9 caracteres (límite -1)' => ['CN-12', 'Valores límite', 'contraseña de 9 caracteres con letras y números', 'Abcdefg12', ['password']],
    'CN-13 10 caracteres (límite)' => ['CN-13', 'Valores límite', 'contraseña de 10 caracteres con letras y números', 'Abcdefgh12', 'ok'],
    'CN-14 solo letras' => ['CN-14', 'Partición de equivalencia', 'contraseña de 12 letras sin números', 'Abcdefghijkl', ['password']],
    'CN-15 solo números' => ['CN-15', 'Partición de equivalencia', 'contraseña de 12 números sin letras', '123456789012', ['password']],
    'CN-16 vacía' => ['CN-16', 'Valores límite', 'contraseña vacía sin "generar"', '', ['password']],
    'CN-17 muy larga' => ['CN-17', 'Valores límite', 'contraseña de 200 caracteres válida', 'A1'.'b' , 'ok'],
]);

it('valida la contraseña inicial al crear un usuario', function (string $id, string $technique, string $input, string $password, array|string $expect) {
    if ($id === 'CN-17') {
        $password = 'A1'.str_repeat('b', 198);
    }

    $r = cnResult($this->actingAs($this->admin)->post('/users', cnUserPayload(['password' => $password])));

    cnVerdict(CN_USERS, $technique, $id, $input, $expect, $r);
})->with('cn_user_password');

dataset('cn_user_role', [
    'CN-18 rol admin' => ['CN-18', 'admin', 'ok'],
    'CN-19 rol manager' => ['CN-19', 'manager', 'ok'],
    'CN-20 rol secretary' => ['CN-20', 'secretary', 'ok'],
    'CN-21 rol member (nace al registrar afiliado)' => ['CN-21', 'member', ['role']],
    'CN-22 rol inexistente' => ['CN-22', 'superadmin', ['role']],
    'CN-23 rol vacío' => ['CN-23', '', ['role']],
]);

it('solo acepta los roles asignables al crear un usuario', function (string $id, string $role, array|string $expect) {
    $r = cnResult($this->actingAs($this->admin)->post('/users', cnUserPayload(['role' => $role])));

    cnVerdict(CN_USERS, 'Partición de equivalencia (rol)', $id, 'rol "'.$role.'"', $expect, $r);
})->with('cn_user_role');

dataset('cn_user_fields', [
    'CN-24 nombre de 255 (límite)' => ['CN-24', 'Valores límite', 'nombre de 255 caracteres', ['name' => 'N'], 255, 'ok'],
    'CN-25 nombre de 256 (límite +1)' => ['CN-25', 'Valores límite', 'nombre de 256 caracteres', ['name' => 'N'], 256, ['name']],
    'CN-26 nombre vacío' => ['CN-26', 'Valores límite', 'nombre vacío', ['name' => ''], 0, ['name']],
    'CN-27 correo sin formato' => ['CN-27', 'Partición de equivalencia', 'correo "sin-arroba"', ['email' => 'sin-arroba'], 0, ['email']],
    'CN-28 correo vacío' => ['CN-28', 'Valores límite', 'correo vacío', ['email' => ''], 0, ['email']],
]);

it('valida nombre y correo del usuario', function (string $id, string $technique, string $input, array $field, int $length, array|string $expect) {
    $payload = cnUserPayload($field);
    if ($length > 0) {
        $key = array_key_first($field);
        $payload[$key] = str_repeat('N', $length);
    }

    $r = cnResult($this->actingAs($this->admin)->post('/users', $payload));

    cnVerdict(CN_USERS, $technique, $id, $input, $expect, $r);
})->with('cn_user_fields');

it('CN-29 correo duplicado', function () {
    cnUser('secretary', ['email' => 'dup@e2e.test']);

    $r = cnResult($this->actingAs($this->admin)->post('/users', cnUserPayload(['email' => 'dup@e2e.test'])));

    cnVerdict(CN_USERS, 'Partición de equivalencia (inválida)', 'CN-29', 'correo ya registrado', ['email'], $r);
});

it('CN-30 contraseña generada: no se escribe y la inicial queda como temporal', function () {
    $r = cnResult($this->actingAs($this->admin)->post('/users', cnUserPayload(['generate' => true, 'password' => ''])));

    $user = User::where('email', 'nuevo@e2e.test')->first();
    cnCheck(CN_USERS, 'Tabla de decisión', 'CN-30', 'generate=1 sin contraseña escrita', 'usuario creado con must_change_password=1',
        $user ? 'creado, must_change_password='.(int) $user->must_change_password : cnOutcome($r),
        $user !== null && (bool) $user->must_change_password);
});

it('CN-31 la contraseña escrita por el admin también es temporal', function () {
    $this->actingAs($this->admin)->post('/users', cnUserPayload());

    $user = User::where('email', 'nuevo@e2e.test')->first();
    cnCheck(CN_USERS, 'Tabla de decisión', 'CN-31', 'contraseña escrita', 'must_change_password=1 y hash distinto del texto',
        $user ? 'must_change_password='.(int) $user->must_change_password : 'no creado',
        $user && $user->must_change_password && Hash::check('Clave-Segura-2026', $user->password) && $user->password !== 'Clave-Segura-2026');
});

// --- Cambio de contraseña temporal (reglas: mínimo 10, letras y números, distinta de la temporal) ---

dataset('cn_forced_password', [
    'CN-32 igual a la temporal' => ['CN-32', 'Partición de equivalencia', 'nueva = temporal', 'Temporal-2026', ['password']],
    'CN-33 9 caracteres' => ['CN-33', 'Valores límite', 'nueva de 9 caracteres', 'Nueva1234', ['password']],
    'CN-34 10 caracteres' => ['CN-34', 'Valores límite', 'nueva de 10 caracteres', 'Nueva12345', 'ok'],
    'CN-35 solo letras' => ['CN-35', 'Partición de equivalencia', 'nueva sin números', 'NuevaClaveLarga', ['password']],
    'CN-36 solo números' => ['CN-36', 'Partición de equivalencia', 'nueva sin letras', '1234567890123', ['password']],
]);

it('exige la política al cambiar la contraseña temporal', function (string $id, string $technique, string $input, string $new, array|string $expect) {
    $user = User::factory()->create(['password' => Hash::make('Temporal-2026'), 'must_change_password' => true])->assignRole('secretary');

    $r = cnResult($this->actingAs($user)->from('/profile')->put('/password', [
        'current_password' => 'Temporal-2026', 'password' => $new, 'password_confirmation' => $new,
    ]));

    cnVerdict(CN_USERS, $technique, $id, $input, $expect, $r);
})->with('cn_forced_password');

it('CN-37 confirmación distinta de la nueva contraseña', function () {
    $user = User::factory()->create(['password' => Hash::make('Temporal-2026'), 'must_change_password' => true])->assignRole('secretary');

    $r = cnResult($this->actingAs($user)->from('/profile')->put('/password', [
        'current_password' => 'Temporal-2026', 'password' => 'Nueva12345', 'password_confirmation' => 'Otra123456',
    ]));

    cnVerdict(CN_USERS, 'Partición de equivalencia (inválida)', 'CN-37', 'confirmación no coincide', ['password'], $r);
});

it('CN-38 contraseña actual incorrecta', function () {
    $user = User::factory()->create(['password' => Hash::make('Temporal-2026'), 'must_change_password' => true])->assignRole('secretary');

    $r = cnResult($this->actingAs($user)->from('/profile')->put('/password', [
        'current_password' => 'no-es', 'password' => 'Nueva12345', 'password_confirmation' => 'Nueva12345',
    ]));

    cnVerdict(CN_USERS, 'Partición de equivalencia (inválida)', 'CN-38', 'contraseña actual incorrecta', ['current_password'], $r);
});

it('CN-39 cambio voluntario (no temporal): la política también exige 10 caracteres con letras y números', function () {
    // Regla de negocio (CLAUDE.md): política mínimo 10, letras y números. En el cambio voluntario el código usa Password::defaults().
    $user = User::factory()->create(['password' => Hash::make('Actual-2026'), 'must_change_password' => false])->assignRole('secretary');

    $r = cnResult($this->actingAs($user)->from('/profile')->put('/password', [
        'current_password' => 'Actual-2026', 'password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh',
    ]));

    cnVerdict(CN_USERS, 'Tabla de decisión', 'CN-39', 'cambio voluntario con "abcdefgh" (8 letras, sin números)', ['password'], $r);
});

// --- Protecciones de administradores ---

it('CN-40 el último administrador activo no se puede degradar, desactivar ni eliminar', function (string $action) {
    // Actor con users.edit/users.delete pero que NO es admin: así se prueba la guarda del último admin y no la de "uno mismo".
    $actor = cnUser('secretary');
    $actor->givePermissionTo(Permission::whereIn('name', ['users.view', 'users.edit', 'users.delete'])->get());

    $r = match ($action) {
        'degradar' => cnResult($this->actingAs($actor)->put("/users/{$this->admin->id}", ['name' => $this->admin->name, 'email' => $this->admin->email, 'role' => 'secretary'])),
        'desactivar' => cnResult($this->actingAs($actor)->patch("/users/{$this->admin->id}/toggle-active")),
        'eliminar' => cnResult($this->actingAs($actor)->delete("/users/{$this->admin->id}")),
    };

    $still = User::find($this->admin->id);
    $id = ['degradar' => 'CN-40', 'desactivar' => 'CN-41', 'eliminar' => 'CN-42'][$action];
    cnCheck(CN_USERS, 'Partición de equivalencia (regla de negocio)', $id, "$action al único administrador activo", 'rechazado y el admin sigue activo con rol admin',
        cnOutcome($r).'; existe='.($still ? 'sí' : 'no').($still ? ', activo='.(int) $still->active.', admin='.(int) $still->hasRole('admin') : ''),
        $r['errors'] !== [] && $still && $still->active && $still->hasRole('admin'));
})->with(['degradar', 'desactivar', 'eliminar']);

it('un administrador no puede desactivarse, eliminarse ni quitarse el rol a sí mismo (hay otro admin)', function (string $action) {
    cnUser('admin');   // hay otro admin: la protección es la de "uno mismo"

    $r = match ($action) {
        'degradarse' => cnResult($this->actingAs($this->admin)->put("/users/{$this->admin->id}", ['name' => 'X', 'email' => $this->admin->email, 'role' => 'secretary'])),
        'desactivarse' => cnResult($this->actingAs($this->admin)->patch("/users/{$this->admin->id}/toggle-active")),
        'eliminarse' => cnResult($this->actingAs($this->admin)->delete("/users/{$this->admin->id}")),
    };

    $id = ['degradarse' => 'CN-43', 'desactivarse' => 'CN-44', 'eliminarse' => 'CN-45'][$action];
    cnVerdict(CN_USERS, 'Partición de equivalencia (regla de negocio)', $id, "el admin intenta $action a sí mismo", ['role', 'user'][$action === 'degradarse' ? 0 : 1] === 'role' ? ['role'] : ['user'], $r);
})->with(['degradarse', 'desactivarse', 'eliminarse']);

it('CN-46 un usuario sin users.* no accede a la gestión de usuarios', function (string $role, int $status) {
    $r = $this->actingAs(cnUser($role))->get('/users');

    cnCheck(CN_USERS, 'Partición de equivalencia (rol)', ['secretary' => 'CN-46', 'manager' => 'CN-47', 'member' => 'CN-48'][$role], "rol $role abre /users", "HTTP $status", 'HTTP '.$r->getStatusCode(), $r->getStatusCode() === $status);
})->with([['secretary', 403], ['manager', 403], ['member', 403]]);
