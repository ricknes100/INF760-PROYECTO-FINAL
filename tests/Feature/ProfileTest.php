<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->seed(RolePermissionSeeder::class));

function pfUser(string $role, array $attributes = []): User
{
    return User::factory()->create($attributes)->assignRole($role);
}

it('muestra el perfil a todos los roles, también con contraseña temporal', function (string $role, bool $temporary) {
    $this->actingAs(pfUser($role, ['must_change_password' => $temporary]))->get('/profile')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Profile/Edit')
            ->where('mustChangePassword', $temporary)->where('auth.user.role', $role)
            ->missing('mustVerifyEmail'))
        ->assertDontSee('Eliminar cuenta')->assertDontSee('Delete Account');
})->with(['admin', 'manager', 'secretary', 'member'])->with([false, true]);

it('la pantalla no ofrece editar los datos ni eliminar la cuenta', function () {
    $source = file_get_contents(resource_path('js/Pages/Profile/Edit.vue'));

    expect($source)->not->toContain('Eliminar cuenta')->not->toContain('profile.update')->not->toContain('profile.destroy')->not->toContain('<input')
        ->and(file_exists(resource_path('js/Pages/Profile/Partials/DeleteUserForm.vue')))->toBeFalse()
        ->and(file_exists(resource_path('js/Pages/Profile/Partials/UpdateProfileInformationForm.vue')))->toBeFalse();
});

it('PATCH /profile responde 405 y no cambia nombre ni correo', function (string $role) {
    $user = pfUser($role, ['name' => 'Original', 'email' => 'original@example.com']);

    $this->actingAs($user)->patch('/profile', ['name' => 'Otro', 'email' => 'otro@example.com'])->assertStatus(405);

    expect($user->fresh()->only('name', 'email'))->toBe(['name' => 'Original', 'email' => 'original@example.com']);
})->with(['admin', 'manager', 'secretary', 'member']);

it('DELETE /profile responde 405 y el usuario sigue existiendo y autenticado', function (string $role) {
    $user = pfUser($role);

    $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertStatus(405);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh())->not->toBeNull();
})->with(['admin', 'manager', 'secretary', 'member']);

it('no existen las rutas para editar o eliminar el propio perfil', function () {
    expect(Route::has('profile.update'))->toBeFalse()->and(Route::has('profile.destroy'))->toBeFalse();
});

it('cambiar la contraseña no altera nombre ni correo aunque vengan en la petición', function () {
    $user = pfUser('member', ['name' => 'Original', 'email' => 'original@example.com']);

    $this->actingAs($user)->from('/profile')->put('/password', [
        'current_password' => 'password', 'password' => 'Nueva-Clave-2027', 'password_confirmation' => 'Nueva-Clave-2027',
        'name' => 'Otro', 'email' => 'otro@example.com',
    ])->assertSessionHasNoErrors()->assertRedirect('/profile');

    $user->refresh();
    expect($user->only('name', 'email'))->toBe(['name' => 'Original', 'email' => 'original@example.com'])
        ->and(Hash::check('Nueva-Clave-2027', $user->password))->toBeTrue();
});

it('con contraseña temporal: ve el perfil, cambia la contraseña y el resto lo redirige', function () {
    $user = pfUser('secretary', ['must_change_password' => true]);

    foreach (['/dashboard', '/members'] as $url) {
        $this->actingAs($user)->get($url)->assertRedirect(route('profile.edit'));
    }
    $this->actingAs($user)->get('/profile')->assertOk();
    $this->actingAs($user)->put('/password', [
        'current_password' => 'password', 'password' => 'Nueva-Clave-2027', 'password_confirmation' => 'Nueva-Clave-2027',
    ])->assertRedirect(route('dashboard'));

    expect($user->fresh()->must_change_password)->toBeFalse();
});
