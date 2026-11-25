<?php

use App\Models\Line;
use App\Models\Stop;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function lineUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

function makeStops(int $n = 3): array
{
    return collect(range(1, $n))->map(fn ($i) => Stop::create([
        'name' => "Parada $i",
        'latitude' => -19.58 - $i / 1000,
        'longitude' => -65.75 - $i / 1000,
    ]))->all();
}

/** Payload válido para crear/editar una línea. */
function linePayload(array $stops, array $override = []): array
{
    return array_merge([
        'name' => 'A',
        'direction' => 'ida',
        'color' => '#0ea5e9',
        'route' => [
            ['lat' => -19.5836, 'lng' => -65.7531],
            ['lat' => -19.5900, 'lng' => -65.7600],
            ['lat' => -19.6000, 'lng' => -65.7700],
        ],
        'selectedStops' => collect($stops)->map(fn ($s, $i) => [
            'id' => $s->id,
            'inBanner' => $i < 2,
        ])->all(),
    ], $override);
}

// ---------------------------------------------------------------------------
// Crear
// ---------------------------------------------------------------------------

test('el admin crea una línea con paradas en orden y distancia calculada', function () {
    $stops = makeStops(3);

    $this->actingAs(lineUser('admin'))
        ->post('/lines', linePayload($stops))
        ->assertRedirect(route('lines.index'));

    $line = Line::firstWhere('name', 'A');
    expect($line)->not->toBeNull()
        ->and($line->color)->toBe('0ea5e9')   // se guarda sin '#'
        ->and($line->active)->toBeTrue();

    $route = $line->route;
    expect((float) $route->distance_km)->toBeGreaterThan(0);

    $pivot = $route->stops()->orderBy('route_stop.stop_order')->get();
    expect($pivot->pluck('id')->all())->toBe(collect($stops)->pluck('id')->all())
        ->and($pivot->pluck('pivot.stop_order')->all())->toBe([1, 2, 3])
        ->and($pivot->pluck('pivot.stop_type')->all())->toBe(['origen', 'intermedio', 'destino'])
        ->and($pivot->pluck('pivot.on_sign')->map(fn ($v) => (bool) $v)->all())->toBe([true, true, false]);
});

test('crear una línea valida los datos con FormRequest', function (array $override, string $campo) {
    $stops = makeStops(3);

    $this->actingAs(lineUser('admin'))
        ->post('/lines', linePayload($stops, $override))
        ->assertSessionHasErrors($campo);

    expect(Line::count())->toBe(0);
})->with([
    'sin nombre'            => [['name' => ''], 'name'],
    'dirección inválida'    => [['direction' => 'lado'], 'direction'],
    'color inválido'        => [['color' => 'zzz'], 'color'],
    'ruta con 1 punto'      => [['route' => [['lat' => -19.5, 'lng' => -65.7]]], 'route'],
    'latitud fuera de rango' => [['route' => [['lat' => 95, 'lng' => 0], ['lat' => 1, 'lng' => 0]]], 'route.0.lat'],
    'una sola parada'       => [['selectedStops' => [['id' => 1]]], 'selectedStops'],
    'parada inexistente'    => [['selectedStops' => [['id' => 999], ['id' => 998]]], 'selectedStops.0.id'],
]);

test('no se aceptan más de 5 paradas en el cartel', function () {
    $stops = makeStops(6);
    $payload = linePayload($stops, [
        'selectedStops' => collect($stops)->map(fn ($s) => ['id' => $s->id, 'inBanner' => true])->all(),
    ]);

    $this->actingAs(lineUser('admin'))
        ->post('/lines', $payload)
        ->assertSessionHasErrors('selectedStops');
});

// ---------------------------------------------------------------------------
// Editar
// ---------------------------------------------------------------------------

test('el admin edita datos, reordena paradas y recalcula la distancia', function () {
    $stops = makeStops(3);
    $admin = lineUser('admin');
    $this->actingAs($admin)->post('/lines', linePayload($stops));
    $line = Line::firstWhere('name', 'A');
    $distanciaAntes = (float) $line->route->distance_km;

    $reordenadas = [$stops[2], $stops[0]]; // 2 paradas, otro orden
    $this->actingAs($admin)
        ->put("/lines/{$line->id}", linePayload($reordenadas, [
            'name' => 'B',
            'direction' => 'vuelta',
            'color' => 'ff0000',
            'route' => [['lat' => -19.58, 'lng' => -65.75], ['lat' => -19.70, 'lng' => -65.75]],
        ]))
        ->assertRedirect(route('lines.index'));

    $line->refresh();
    expect($line->name)->toBe('B')
        ->and($line->direction)->toBe('vuelta')
        ->and($line->color)->toBe('ff0000')
        ->and((float) $line->route->distance_km)->not->toBe($distanciaAntes);

    $pivot = $line->route->stops()->orderBy('route_stop.stop_order')->get();
    expect($pivot->pluck('id')->all())->toBe([$stops[2]->id, $stops[0]->id])
        ->and($pivot->pluck('pivot.stop_type')->all())->toBe(['origen', 'destino']);
});

test('al editar sin redibujar se conserva la distancia', function () {
    $stops = makeStops(3);
    $admin = lineUser('admin');
    $this->actingAs($admin)->post('/lines', linePayload($stops));
    $line = Line::firstWhere('name', 'A');
    $distancia = (float) $line->route->distance_km;

    $payload = linePayload($stops, ['name' => 'C']);
    unset($payload['route']);

    $this->actingAs($admin)->put("/lines/{$line->id}", $payload)->assertRedirect();

    expect($line->fresh()->name)->toBe('C')
        ->and((float) $line->fresh()->route->distance_km)->toBe($distancia);
});

// ---------------------------------------------------------------------------
// Desactivar
// ---------------------------------------------------------------------------

test('desactivar una línea la marca inactiva sin borrarla', function () {
    $line = Line::create(['name' => 'Z', 'direction' => 'ida', 'color' => '000', 'active' => true]);

    $this->actingAs(lineUser('admin'))
        ->delete("/lines/{$line->id}")
        ->assertRedirect(route('lines.index'));

    expect($line->fresh()->active)->toBeFalse();
    $this->assertDatabaseHas('lines', ['id' => $line->id]);
});

// ---------------------------------------------------------------------------
// Permisos por rol
// ---------------------------------------------------------------------------

test('permisos de líneas por rol', function (string $role, bool $puedeCrear, bool $puedeEditar, bool $puedeDesactivar) {
    $stops = makeStops(3);
    $line = Line::create(['name' => 'Q', 'direction' => 'ida', 'color' => '000', 'active' => true]);
    $user = lineUser($role);

    $esperado = fn (bool $ok) => $ok ? 302 : 403;

    $this->actingAs($user)->post('/lines', linePayload($stops))
        ->assertStatus($esperado($puedeCrear));
    $this->actingAs($user)->put("/lines/{$line->id}", linePayload($stops, ['name' => 'W']))
        ->assertStatus($esperado($puedeEditar));
    $this->actingAs($user)->delete("/lines/{$line->id}")
        ->assertStatus($esperado($puedeDesactivar));
})->with([
    'admin'     => ['admin', true, true, true],
    'manager'   => ['manager', false, false, false],
    'secretary' => ['secretary', false, false, false],
    'member'    => ['member', false, false, false],
]);

test('un invitado no puede crear, editar ni desactivar líneas', function () {
    $line = Line::create(['name' => 'Q', 'direction' => 'ida', 'color' => '000', 'active' => true]);

    $this->post('/lines', [])->assertRedirect('/login');
    $this->put("/lines/{$line->id}", [])->assertRedirect('/login');
    $this->delete("/lines/{$line->id}")->assertRedirect('/login');
});
