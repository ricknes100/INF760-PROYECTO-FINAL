<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

require_once __DIR__.'/../../Helpers/blackbox.php';

beforeEach(function () {
    cnSetup();
    RateLimiter::clear('x');
    $this->u = User::factory()->create(['email' => 'login@e2e.test', 'password' => Hash::make('Clave-Valida-2026')])->assignRole('secretary');
});

const CN_LOGIN = 'Inicio de sesión';

function cnLogin(string $email, string $password): array
{
    return cnResult(test()->post('/login', ['email' => $email, 'password' => $password]));
}

dataset('cn_login', [
    'CN-01 credenciales válidas' => ['CN-01', 'Partición de equivalencia (válida)', 'correo y contraseña correctos', 'login@e2e.test', 'Clave-Valida-2026', 'ok', true],
    'CN-02 contraseña incorrecta' => ['CN-02', 'Partición de equivalencia (inválida)', 'correo correcto, contraseña incorrecta', 'login@e2e.test', 'otra-clave', ['email'], false],
    'CN-03 correo inexistente' => ['CN-03', 'Partición de equivalencia (inválida)', 'correo que no existe', 'noexiste@e2e.test', 'Clave-Valida-2026', ['email'], false],
    'CN-04 correo sin formato' => ['CN-04', 'Partición de equivalencia (inválida)', 'correo "abc" sin @', 'abc', 'Clave-Valida-2026', ['email'], false],
    'CN-05 correo vacío' => ['CN-05', 'Valores límite (vacío)', 'correo vacío', '', 'Clave-Valida-2026', ['email'], false],
    'CN-06 contraseña vacía' => ['CN-06', 'Valores límite (vacío)', 'contraseña vacía', 'login@e2e.test', '', ['password'], false],
]);

it('valida las particiones de entrada del inicio de sesión', function (string $id, string $technique, string $input, string $email, string $password, array|string $expect, bool $authenticated) {
    $r = cnLogin($email, $password);

    cnVerdict(CN_LOGIN, $technique, $id, $input, $expect, $r);
    expect(auth()->check())->toBe($authenticated);
})->with('cn_login');

it('CN-07 usuario inactivo no entra aunque la contraseña sea correcta', function () {
    $this->u->forceFill(['active' => false])->save();

    $r = cnLogin('login@e2e.test', 'Clave-Valida-2026');

    cnVerdict(CN_LOGIN, 'Partición de equivalencia (inválida)', 'CN-07', 'usuario inactivo con contraseña correcta', ['email'], $r);
    expect(auth()->check())->toBeFalse();
});

it('CN-08 contraseña temporal: entra pero solo puede cambiarla', function () {
    $this->u->forceFill(['must_change_password' => true])->save();

    $login = cnLogin('login@e2e.test', 'Clave-Valida-2026');
    $redirect = $this->get('/dashboard');
    $obtained = 'login '.cnOutcome($login).'; /dashboard → '.$redirect->getStatusCode().' '.$redirect->headers->get('Location');

    cnCheck(CN_LOGIN, 'Tabla de decisión', 'CN-08', 'must_change_password=1, contraseña correcta, luego GET /dashboard', 'login aceptado y /dashboard redirige a /profile', $obtained,
        $login['errors'] === [] && $redirect->isRedirect() && str_ends_with((string) $redirect->headers->get('Location'), '/profile'));
});

it('bloquea tras 5 intentos fallidos (límite 4 / 5 / 6)', function (int $attempts, bool $blockedNext) {
    for ($i = 0; $i < $attempts; $i++) {
        cnLogin('login@e2e.test', 'mala-clave-'.$i);
    }
    // Siguiente intento con la contraseña CORRECTA.
    $r = cnLogin('login@e2e.test', 'Clave-Valida-2026');
    $blocked = $r['errors'] !== [];

    $id = ['CN-09', 'CN-10', 'CN-11'][array_search($attempts, [4, 5, 6])];
    cnCheck(CN_LOGIN, 'Valores límite (intentos)', $id, "$attempts intentos fallidos y luego la contraseña correcta",
        $blockedNext ? 'bloqueado (throttle)' : 'acceso permitido', $blocked ? 'bloqueado (throttle)' : 'acceso permitido', $blocked === $blockedNext);
})->with([[4, false], [5, true], [6, true]]);
