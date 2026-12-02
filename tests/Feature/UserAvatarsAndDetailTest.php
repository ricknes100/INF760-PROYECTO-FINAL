<?php

use App\Models\Member;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Helpers/reports.php';

const AV_PHOTO = 'photos/secreto-abc123.jpg';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    User::where('email', 'like', '%@sindicato.com')->delete();   // sin usuarios demo
    Storage::fake('local');
});

function avUser(string $role, array $attrs = []): User
{
    return User::factory()->create($attrs)->assignRole($role);
}

/** Afiliado con usuario (rol member) y, opcionalmente, foto en el disco privado. */
function avMember(string $ci, bool $photo = true, ?string $path = null): Member
{
    $member = rpMember($ci, 'Rosa', 'Quispe', 'Mamani');
    $member->user->assignRole('member');

    if ($photo) {
        $path ??= 'photos/secreto-'.$ci.'.jpg';
        Storage::disk('local')->put($path, 'JPEGDATA');
        $member->person->update(['photo' => $path]);
    }

    return $member;
}

function avUrl(Member $member): string
{
    return route('members.photo', $member).'?v='.substr(md5($member->person->fresh()->photo), 0, 8);
}

function avProps($response): array
{
    return $response->viewData('page')['props'];
}

/** Usuario con SOLO users.view (sin members.view). */
function avViewerWithoutMembers(): User
{
    return User::factory()->create()->givePermissionTo('users.view');
}

// ---------------------------------------------------------------------------
// avatar_url en la lista
// ---------------------------------------------------------------------------

describe('avatar_url en la lista de usuarios', function () {
    it('es la URL protegida de la foto para un afiliado con foto y null para los demás', function () {
        $admin = avUser('admin');
        $manager = avUser('manager');
        $secretary = avUser('secretary');
        $withPhoto = avMember('8000001');
        $withoutPhoto = avMember('8000002', photo: false);

        $props = avProps($this->actingAs($admin)->get('/users')->assertOk());
        $byEmail = collect($props['users']['data'])->keyBy('email');

        expect($byEmail[$withPhoto->user->email]['avatar_url'])->toBe(avUrl($withPhoto))
            ->and($byEmail[$withPhoto->user->email]['avatar_url'])->toContain("/members/{$withPhoto->id}/photo?v=")
            ->and($byEmail[$withoutPhoto->user->email]['avatar_url'])->toBeNull()
            ->and($byEmail[$admin->email]['avatar_url'])->toBeNull()
            ->and($byEmail[$manager->email]['avatar_url'])->toBeNull()
            ->and($byEmail[$secretary->email]['avatar_url'])->toBeNull();
    });

    it('nunca envía la ruta interna de la foto (people.photo)', function () {
        $admin = avUser('admin');
        $member = avMember('8000001', path: 'photos/ruta-interna-SECRETA.jpg');

        $response = $this->actingAs($admin)->get('/users')->assertOk();
        $json = json_encode(avProps($response));

        expect($json)->not->toContain('ruta-interna-SECRETA')->not->toContain('"photo"')
            ->and($response->getContent())->not->toContain('ruta-interna-SECRETA')
            ->and(collect(avProps($response)['users']['data'])->pluck('avatar_url')->filter()->first())->toContain("/members/{$member->id}/photo?v=");
    });

    it('quien no tiene members.view no recibe el avatar de los afiliados (verá la silueta)', function () {
        $viewer = avViewerWithoutMembers();
        avMember('8000001');

        $props = avProps($this->actingAs($viewer)->get('/users')->assertOk());

        expect(collect($props['users']['data'])->pluck('avatar_url')->filter()->all())->toBe([]);
    });

    it('el listado no genera consultas N+1 con más usuarios y afiliados', function () {
        $admin = avUser('admin');

        $queries = function () use ($admin) {
            $this->actingAs($admin)->get('/users')->assertOk();   // calienta permisos
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($admin)->get('/users')->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        foreach (range(1, 2) as $i) {
            avMember("810000$i");
        }
        $few = $queries();

        foreach (range(3, 12) as $i) {
            avMember(str_pad("81000$i", 7, '0'));
            avUser('secretary');
        }

        expect($queries())->toBe($few);
    });
});

// ---------------------------------------------------------------------------
// La foto sigue protegida
// ---------------------------------------------------------------------------

describe('foto protegida', function () {
    it('el admin (members.view) abre la foto del afiliado por esa URL', function () {
        $member = avMember('8000001');

        $response = $this->actingAs(avUser('admin'))->get(route('members.photo', $member))->assertOk();

        expect($response->streamedContent())->toBe('JPEGDATA')
            ->and($response->headers->get('Cache-Control'))->toContain('private');
    });

    it('el propio afiliado abre su foto', function () {
        $member = avMember('8000001');

        $this->actingAs($member->user)->get(route('members.photo', $member))->assertOk();
    });

    it('un usuario sin permiso recibe 403 al abrir la foto de otro afiliado', function (string $role) {
        $member = avMember('8000001');
        $other = $role === 'member' ? avMember('8000002', photo: false)->user : avUser($role);

        $this->actingAs($other)->get(route('members.photo', $member))->assertForbidden();
    })->with(['member', 'manager']);

    it('un invitado es redirigido al login', function () {
        $member = avMember('8000001');

        $this->get(route('members.photo', $member))->assertRedirect('/login');
    });
});

// ---------------------------------------------------------------------------
// auth.user.avatar_url (menú superior)
// ---------------------------------------------------------------------------

describe('avatar del menú superior (auth.user.avatar_url)', function () {
    it('es la foto para un afiliado con foto y null para los demás', function () {
        $withPhoto = avMember('8000001');
        $without = avMember('8000002', photo: false);

        $avatar = fn (User $user) => avProps($this->actingAs($user)->get('/dashboard')->assertOk())['auth']['user']['avatar_url'];

        expect($avatar($withPhoto->user))->toBe(avUrl($withPhoto))
            ->and($avatar($without->user))->toBeNull()
            ->and($avatar(avUser('admin')))->toBeNull()
            ->and($avatar(avUser('manager')))->toBeNull()
            ->and($avatar(avUser('secretary')))->toBeNull();
    });

    it('nunca comparte la ruta interna de la foto', function () {
        $member = avMember('8000001', path: 'photos/ruta-interna-SECRETA.jpg');

        $response = $this->actingAs($member->user)->get('/dashboard')->assertOk();

        expect($response->getContent())->not->toContain('ruta-interna-SECRETA');
    });
});

// ---------------------------------------------------------------------------
// GET /users/{user}
// ---------------------------------------------------------------------------

describe('ver información de un usuario', function () {
    it('el admin recibe los datos del usuario (con rol en español, estado y permisos agrupados)', function () {
        $admin = avUser('admin');
        $user = avUser('secretary', ['name' => 'Beto Secre', 'email' => 'beto@example.com', 'must_change_password' => true]);

        $response = $this->actingAs($admin)->getJson(route('users.show', $user))->assertOk();

        $response->assertJsonPath('id', $user->id)->assertJsonPath('name', 'Beto Secre')->assertJsonPath('email', 'beto@example.com')
            ->assertJsonPath('role', 'secretary')->assertJsonPath('role_label', 'Secretario')
            ->assertJsonPath('active', true)->assertJsonPath('must_change_password', true)
            ->assertJsonPath('last_login_at', null)->assertJsonPath('avatar_url', null)->assertJsonPath('member', null);
        expect($response->json('created_at'))->toMatch('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/');

        $permissions = collect($response->json('permissions'))->keyBy('module');
        expect($permissions['members'])->toBe(['module' => 'members', 'label' => 'Afiliados', 'actions' => ['Ver', 'Crear', 'Editar']])
            ->and($permissions['payments']['actions'])->toBe(['Ver', 'Crear'])
            ->and($permissions['lines']['actions'])->toBe(['Ver'])
            ->and($permissions->has('users'))->toBeFalse()      // el secretario no gestiona usuarios
            ->and($permissions->has('reports'))->toBeFalse();
    });

    it('un inactivo, con último ingreso, se muestra como tal', function () {
        $user = avUser('manager', ['active' => false, 'last_login_at' => '2026-11-20 08:30:00']);

        $response = $this->actingAs(avUser('admin'))->getJson(route('users.show', $user))->assertOk();

        $response->assertJsonPath('active', false)->assertJsonPath('last_login_at', '2026-11-20 08:30')->assertJsonPath('role_label', 'Gerente (Directiva)');
    });

    it('para un afiliado agrega sus datos y la URL de su foto (solo con members.view)', function () {
        $member = avMember('8000001');
        $member->update(['status' => 'suspendido']);
        \App\Models\Vehicle::where('member_id', $member->id)->first()
            ?: \App\Models\Vehicle::create(['member_id' => $member->id, 'plate' => 'AV-1', 'brand' => 'Toyota', 'model' => '2015', 'ruat' => 'AV1', 'available' => true]);

        $response = $this->actingAs(avUser('admin'))->getJson(route('users.show', $member->user))->assertOk();

        $response->assertJsonPath('avatar_url', avUrl($member))
            ->assertJsonPath('role', 'member')->assertJsonPath('role_label', 'Afiliado')
            ->assertJsonPath('member.ci', '8000001')->assertJsonPath('member.full_name', 'Quispe Mamani Rosa')
            ->assertJsonPath('member.phone', '70000000')->assertJsonPath('member.status', 'suspendido')
            ->assertJsonPath('member.affiliation_date', '2020-02-15')
            ->assertJsonPath('member.license_number', 'L8000001')->assertJsonPath('member.license_expiration', '2030-06-30')
            ->assertJsonPath('member.vehicles_count', $member->vehicles()->count());
    });

    it('sin members.view no aparecen los datos de afiliado ni su foto', function () {
        $member = avMember('8000001');

        $response = $this->actingAs(avViewerWithoutMembers())->getJson(route('users.show', $member->user))->assertOk();

        $response->assertJsonPath('member', null)->assertJsonPath('avatar_url', null);
        expect($response->getContent())->not->toContain('8000001')->not->toContain('Quispe');
    });

    it('nunca incluye contraseña, hash, token ni la ruta interna de la foto', function () {
        $member = avMember('8000001', path: 'photos/ruta-interna-SECRETA.jpg');
        $member->user->forceFill(['remember_token' => 'TOKEN-SECRETO-123'])->save();

        $response = $this->actingAs(avUser('admin'))->getJson(route('users.show', $member->user))->assertOk();
        $body = $response->getContent();

        expect($body)->not->toContain($member->user->password)->not->toContain('TOKEN-SECRETO-123')->not->toContain('remember_token')
            ->not->toContain('"password"')->not->toContain('ruta-interna-SECRETA')->not->toContain('"photo"')
            ->and(array_keys($response->json()))->toBe([
                'id', 'name', 'email', 'role', 'role_label', 'active', 'must_change_password',
                'last_login_at', 'created_at', 'avatar_url', 'permissions', 'member',
            ]);
    });

    it('gerente, secretario y afiliado reciben 403; un invitado va al login', function (string $role) {
        $target = avUser('secretary');

        $this->actingAs(avUser($role))->getJson(route('users.show', $target))->assertForbidden();
    })->with(['manager', 'secretary', 'member']);

    it('un invitado es redirigido al login', function () {
        $this->get(route('users.show', avUser('secretary')))->assertRedirect('/login');
    });

    it('un usuario inexistente responde 404', function () {
        $this->actingAs(avUser('admin'))->getJson('/users/99999')->assertNotFound();
    });
});

// ---------------------------------------------------------------------------
// Las acciones del servidor siguen igual
// ---------------------------------------------------------------------------

describe('acciones del servidor', function () {
    it('toggle-active, reset-password y destroy siguen exigiendo permisos y respetando protecciones', function () {
        $target = avUser('secretary');

        foreach (['manager', 'secretary', 'member'] as $role) {
            $user = avUser($role);
            $this->actingAs($user)->patch("/users/{$target->id}/toggle-active")->assertForbidden();
            $this->actingAs($user)->post("/users/{$target->id}/reset-password", ['generate' => true])->assertForbidden();
            $this->actingAs($user)->delete("/users/{$target->id}")->assertForbidden();
        }
        expect($target->fresh()->active)->toBeTrue()->and(User::find($target->id))->not->toBeNull();

        // El admin no puede desactivarse ni eliminarse a sí mismo (la interfaz solo oculta las opciones).
        $admin = avUser('admin');
        $this->actingAs($admin)->patch("/users/{$admin->id}/toggle-active")->assertSessionHasErrors(['user' => 'No puedes desactivar tu propia cuenta.']);
        $this->actingAs($admin)->delete("/users/{$admin->id}")->assertSessionHasErrors(['user' => 'No puedes eliminar tu propia cuenta desde aquí.']);
        expect($admin->fresh()->active)->toBeTrue();

        // Y sí puede con otro usuario.
        $this->actingAs($admin)->patch("/users/{$target->id}/toggle-active")->assertSessionHasNoErrors();
        expect($target->fresh()->active)->toBeFalse();
    });

    it('la fila de la lista marca al propio usuario (la interfaz oculta desactivar y eliminar sobre uno mismo)', function () {
        $admin = avUser('admin');
        $other = avUser('secretary');

        $rows = collect(avProps($this->actingAs($admin)->get('/users')->assertOk())['users']['data'])->keyBy('email');

        expect($rows[$admin->email]['is_self'])->toBeTrue()->and($rows[$other->email]['is_self'])->toBeFalse();
    });
});
