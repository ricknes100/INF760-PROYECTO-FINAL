<?php

use App\Models\Line;
use App\Models\Stop;
use App\Models\User;
use App\Support\Geo;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Helpers/assignments.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function lineUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

function makeStops(int $n = 3): array
{
    static $seq = 0;

    return collect(range(1, $n))->map(function ($i) use (&$seq) {
        $seq++;

        return Stop::create([
            'name' => "Parada $seq",
            'latitude' => -19.58 - $seq / 1000,
            'longitude' => -65.75 - $seq / 1000,
        ]);
    })->all();
}

/** Trazo que pasa por las paradas dadas; con $extra, un punto intermedio (no parada) en cada tramo. */
function pathOf(array $stops, bool $extra = false): array
{
    $points = [];
    foreach (array_values($stops) as $i => $stop) {
        $point = ['lat' => (float) $stop->latitude, 'lng' => (float) $stop->longitude];
        if ($extra && $i > 0) {
            $previous = $points[array_key_last($points)];
            $points[] = [
                'lat' => round(($previous['lat'] + $point['lat']) / 2, 6),
                'lng' => round(($previous['lng'] + $point['lng']) / 2, 6),
            ];
        }
        $points[] = $point;
    }

    return $points;
}

/** Un sentido: trazo + paradas (por defecto el cartel lleva min(5, n) paradas desde el inicio). */
function dirPayload(array $stops, ?array $path = null, ?array $marked = null): array
{
    $marked ??= range(0, min(5, count($stops)) - 1);

    return [
        'path' => $path ?? pathOf($stops),
        'stops' => collect($stops)->map(fn ($s, $i) => ['id' => $s->id, 'inBanner' => in_array($i, $marked, true)])->all(),
    ];
}

/** Payload válido para crear/editar una línea (ida y vuelta). */
function linePayload(array $idaStops, ?array $vueltaStops = null, array $override = []): array
{
    return array_merge([
        'name' => 'A',
        'color' => '#0ea5e9',
        'ida' => dirPayload($idaStops),
        'vuelta' => dirPayload($vueltaStops ?? array_reverse($idaStops)),
    ], $override);
}

function createLine($test, array $stops, array $override = [], ?User $user = null): Line
{
    $payload = linePayload($stops, null, $override);
    $test->actingAs($user ?? lineUser('admin'))->post('/lines', $payload)->assertRedirect(route('lines.index'));

    return Line::where('name', $payload['name'])->where('direction', 'ida')->firstOrFail();
}

// ---------------------------------------------------------------------------
// Crear
// ---------------------------------------------------------------------------

test('crear una línea crea ida y vuelta con ruta, trazo, paradas ordenadas y distancia', function () {
    $stops = makeStops(3);

    $this->actingAs(lineUser('admin'))->post('/lines', linePayload($stops))
        ->assertRedirect(route('lines.index'));

    expect(Line::where('name', 'A')->count())->toBe(2);

    $ida = Line::where('name', 'A')->where('direction', 'ida')->first();
    $vuelta = Line::where('name', 'A')->where('direction', 'vuelta')->first();

    expect($ida->color)->toBe('0ea5e9')   // se guarda sin '#'
        ->and($ida->active)->toBeTrue()
        ->and($vuelta->color)->toBe('0ea5e9');

    expect($ida->route->path)->toBe(pathOf($stops))
        ->and($vuelta->route->path)->toBe(array_reverse(pathOf($stops)))
        ->and((float) $ida->route->distance_km)->toBe(Geo::distanceKm(pathOf($stops)))
        ->and((float) $ida->route->distance_km)->toBeGreaterThan(0);

    $pivot = $ida->route->stops()->orderBy('route_stop.stop_order')->get();
    expect($pivot->pluck('id')->all())->toBe(collect($stops)->pluck('id')->all())
        ->and($pivot->pluck('pivot.stop_order')->all())->toBe([1, 2, 3])
        ->and($pivot->pluck('pivot.stop_type')->all())->toBe(['origen', 'intermedio', 'destino'])
        ->and($pivot->pluck('pivot.on_sign')->map(fn ($v) => (bool) $v)->all())->toBe([true, true, true]);

    $back = $vuelta->route->stops()->orderBy('route_stop.stop_order')->get();
    expect($back->pluck('id')->all())->toBe(array_reverse(collect($stops)->pluck('id')->all()));
});

test('un error en la vuelta no deja la ida creada (transacción)', function () {
    $stops = makeStops(3);
    $payload = linePayload($stops);
    $payload['vuelta']['path'] = [['lat' => 1, 'lng' => 1]];

    $this->actingAs(lineUser('admin'))->post('/lines', $payload)->assertSessionHasErrors('vuelta.path');

    expect(Line::count())->toBe(0);
});

test('el índice único impide dos filas con el mismo nombre y sentido', function () {
    Line::create(['name' => 'Z', 'direction' => 'ida', 'color' => '000', 'active' => true]);

    expect(fn () => Line::create(['name' => 'Z', 'direction' => 'ida', 'color' => '000', 'active' => true]))
        ->toThrow(\Illuminate\Database\QueryException::class);
});

// ---------------------------------------------------------------------------
// Validaciones
// ---------------------------------------------------------------------------

test('crear una línea rechaza datos inválidos', function (Closure $mutate, string $campo) {
    $stops = makeStops(6);
    $payload = linePayload($stops);
    $payload = $mutate($payload, $stops);

    $this->actingAs(lineUser('admin'))
        ->post('/lines', $payload)
        ->assertSessionHasErrors($campo);

    expect(Line::count())->toBe(0);
})->with([
    'sin nombre' => [fn ($p) => array_merge($p, ['name' => '']), 'name'],
    'color inválido' => [fn ($p) => array_merge($p, ['color' => 'zzz']), 'color'],
    'sin vuelta' => [function ($p) { unset($p['vuelta']); return $p; }, 'vuelta'],
    'trazo con 1 punto' => [function ($p) { $p['ida']['path'] = [['lat' => -19.5, 'lng' => -65.7]]; return $p; }, 'ida.path'],
    'latitud fuera de rango' => [function ($p) { $p['ida']['path'][1]['lat'] = 95; return $p; }, 'ida.path.1.lat'],
    'latitud menor al rango' => [function ($p) { $p['vuelta']['path'][0]['lat'] = -91; return $p; }, 'vuelta.path.0.lat'],
    'longitud fuera de rango' => [function ($p) { $p['ida']['path'][2]['lng'] = 181; return $p; }, 'ida.path.2.lng'],
    'más de 500 puntos' => [function ($p) {
        $p['ida']['path'] = collect(range(1, 501))->map(fn ($i) => ['lat' => -19 - $i / 10000, 'lng' => -65])->all();
        return $p;
    }, 'ida.path'],
    'una sola parada' => [function ($p, $s) { $p['ida']['stops'] = [['id' => $s[0]->id, 'inBanner' => true]]; return $p; }, 'ida.stops'],
    'parada inexistente' => [function ($p) { $p['ida']['stops'][0]['id'] = 99999; return $p; }, 'ida.stops.0.id'],
    'parada repetida' => [function ($p) { $p['vuelta']['stops'][1]['id'] = $p['vuelta']['stops'][0]['id']; return $p; }, 'vuelta.stops.1.id'],
    'cartel con menos de 5 (ruta de 6)' => [function ($p, $s) { $p['ida'] = dirPayload($s, null, [0, 1, 2, 3]); return $p; }, 'ida.stops'],
    'cartel con más de 5 (ruta de 6)' => [function ($p, $s) { $p['ida'] = dirPayload($s, null, [0, 1, 2, 3, 4, 5]); return $p; }, 'ida.stops'],
    'cartel sin todas las paradas (ruta de 3)' => [function ($p, $s) { $p['vuelta'] = dirPayload(array_slice($s, 0, 3), null, [0, 1]); return $p; }, 'vuelta.stops'],
]);

test('el cartel de una ruta con menos de 5 paradas lleva todas', function () {
    $stops = makeStops(4);

    $this->actingAs(lineUser('admin'))->post('/lines', linePayload($stops))->assertSessionHasNoErrors();

    expect(Line::count())->toBe(2);
});

test('el mensaje del cartel está en español', function () {
    $stops = makeStops(6);
    $payload = linePayload($stops, null, ['ida' => dirPayload($stops, null, [0, 1, 2])]);

    $this->actingAs(lineUser('admin'))->post('/lines', $payload)
        ->assertSessionHasErrors(['ida.stops' => 'El cartel de la ida debe tener exactamente 5 paradas (seleccionaste 3).']);
});

test('no se acepta un nombre ya usado por otra línea', function () {
    $stops = makeStops(3);
    createLine($this, $stops);

    $this->actingAs(lineUser('admin'))
        ->post('/lines', linePayload($stops))
        ->assertSessionHasErrors(['name' => 'El identificador A ya está en uso.']);

    expect(Line::count())->toBe(2);
});

// ---------------------------------------------------------------------------
// Reabrir (listado)
// ---------------------------------------------------------------------------

test('el listado devuelve exactamente los mismos puntos y paradas guardados', function () {
    $stops = makeStops(3);
    createLine($this, $stops);

    $this->actingAs(lineUser('admin'))->get('/lines')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Lines/Index')
            ->has('lines.data', 1)
            ->where('lines.data.0.name', 'A')
            ->where('lines.data.0.directions.ida.path', pathOf($stops))
            ->where('lines.data.0.directions.vuelta.path', array_reverse(pathOf($stops)))
            ->where('lines.data.0.directions.ida.origin', $stops[0]->name)
            ->where('lines.data.0.directions.ida.destination', $stops[2]->name)
            ->where('lines.data.0.directions.vuelta.origin', $stops[2]->name)
            ->where('lines.data.0.directions.ida.stops.1.order', 2)
            ->where('lines.data.0.directions.ida.stops.0.on_sign', true)
            ->where('lines.data.0.directions.ida.distance_km', Geo::distanceKm(pathOf($stops)))
        );
});

// ---------------------------------------------------------------------------
// Editar
// ---------------------------------------------------------------------------

test('editar un solo punto cambia solo ese punto y recalcula la distancia', function () {
    $stops = makeStops(3);
    $original = pathOf($stops, extra: true);   // 5 puntos: paradas en los índices 0, 2 y 4
    $ida = createLine($this, $stops, ['ida' => dirPayload($stops, $original)]);
    $before = $ida->route->fresh();
    $vueltaPath = Line::where('name', 'A')->where('direction', 'vuelta')->first()->route->path;

    $path = $original;
    $path[1] = ['lat' => -19.6500, 'lng' => -65.8000];   // solo el punto 2, que no es una parada

    $payload = linePayload($stops, null, ['ida' => dirPayload($stops, $path)]);
    $this->actingAs(lineUser('admin'))->put("/lines/{$ida->id}", $payload)->assertRedirect(route('lines.index'));

    $route = $ida->route()->first();
    expect($route->path)->toHaveCount(5)
        ->and($route->path[0])->toBe($original[0])
        ->and($route->path[1])->toBe($path[1])
        ->and(array_slice($route->path, 2))->toBe(array_slice($original, 2))
        ->and((float) $route->distance_km)->toBe(Geo::distanceKm($path))
        ->and((float) $route->distance_km)->not->toBe((float) $before->distance_km);

    // La otra dirección no se toca.
    expect(Line::where('name', 'A')->where('direction', 'vuelta')->first()->route->path)->toBe($vueltaPath);
});

test('editar solo un sentido deja intacto el otro', function () {
    $stops = makeStops(3);
    $ida = createLine($this, $stops);

    $nuevo = [$stops[2], $stops[0]];
    $this->actingAs(lineUser('admin'))->put("/lines/{$ida->id}", [
        'name' => 'A', 'color' => '0ea5e9',
        'ida' => dirPayload($nuevo),
    ])->assertRedirect(route('lines.index'));

    $pivot = $ida->route->stops()->orderBy('route_stop.stop_order')->get();
    expect($pivot->pluck('id')->all())->toBe([$stops[2]->id, $stops[0]->id])
        ->and($pivot->pluck('pivot.stop_type')->all())->toBe(['origen', 'destino']);

    $vuelta = Line::where('name', 'A')->where('direction', 'vuelta')->first();
    expect($vuelta->route->stops()->count())->toBe(3);
});

test('renombrar o recolorear actualiza las dos direcciones', function () {
    $stops = makeStops(3);
    $ida = createLine($this, $stops);

    $this->actingAs(lineUser('admin'))->put("/lines/{$ida->id}", ['name' => 'B', 'color' => '#ff0000'])
        ->assertRedirect(route('lines.index'));

    expect(Line::where('name', 'B')->pluck('direction')->sort()->values()->all())->toBe(['ida', 'vuelta'])
        ->and(Line::where('name', 'B')->pluck('color')->unique()->all())->toBe(['ff0000'])
        ->and(Line::where('name', 'A')->count())->toBe(0);
});

test('al editar se puede conservar el mismo nombre pero no tomar el de otra línea', function () {
    $stops = makeStops(3);
    $a = createLine($this, $stops);
    createLine($this, $stops, ['name' => 'B']);

    $admin = lineUser('admin');
    $this->actingAs($admin)->put("/lines/{$a->id}", ['name' => 'A', 'color' => '000'])->assertSessionHasNoErrors();
    $this->actingAs($admin)->put("/lines/{$a->id}", ['name' => 'B', 'color' => '000'])
        ->assertSessionHasErrors(['name' => 'El identificador B ya está en uso.']);
});

test('desactivar y activar afecta a las dos direcciones', function () {
    $stops = makeStops(3);
    $ida = createLine($this, $stops);
    $admin = lineUser('admin');

    $this->actingAs($admin)->delete("/lines/{$ida->id}")->assertRedirect(route('lines.index'));
    expect(Line::where('name', 'A')->pluck('active')->map(fn ($v) => (bool) $v)->unique()->all())->toBe([false]);

    $this->actingAs($admin)->put("/lines/{$ida->id}", ['name' => 'A', 'active' => true])->assertRedirect();
    expect(Line::where('name', 'A')->pluck('active')->map(fn ($v) => (bool) $v)->unique()->all())->toBe([true])
        ->and(Line::count())->toBe(2);   // nunca se borra
});

// ---------------------------------------------------------------------------
// Asignados y consultas
// ---------------------------------------------------------------------------

test('asignados: suma las asignaciones aprobadas de hoy de ambas direcciones o null si no hay', function () {
    $stops = makeStops(3);
    $ida = createLine($this, $stops);
    $vuelta = Line::where('name', 'A')->where('direction', 'vuelta')->first();
    createLine($this, $stops, ['name' => 'B']);

    $m1 = makeEligibleMember();
    $m2 = makeEligibleMember();
    $m3 = makeEligibleMember();
    $today = now()->toDateString();
    $m1->lines()->attach($ida->id, ['date' => $today, 'status' => 'aprobado']);
    $m2->lines()->attach($vuelta->id, ['date' => $today, 'status' => 'aprobado']);
    $m3->lines()->attach($ida->id, ['date' => $today, 'status' => 'cancelado']);        // no cuenta
    $m3->lines()->attach($ida->id, ['date' => now()->subDay()->toDateString(), 'status' => 'aprobado']);   // otro día

    $this->actingAs(lineUser('admin'))->get('/lines')
        ->assertInertia(fn (Assert $page) => $page
            ->where('lines.data.0.name', 'A')->where('lines.data.0.assigned', 2)
            ->where('lines.data.1.name', 'B')->where('lines.data.1.assigned', null)
        );
});

test('el listado no genera consultas N+1', function () {
    $count = function (int $lines) {
        DB::table('lines')->update(['pair_id' => null]);   // la FK (restrict) impide borrar una pareja de golpe
        Line::query()->delete();
        $stops = makeStops(3);
        foreach (range(1, $lines) as $i) {
            createLine($this, $stops, ['name' => 'L'.chr(64 + $i)]);
        }

        $admin = lineUser('admin');
        $this->actingAs($admin)->get('/lines')->assertOk();   // calienta sesión/permisos

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->get('/lines')->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $few = $count(2);
    $many = $count(12);

    expect($many)->toBe($few);
});

// ---------------------------------------------------------------------------
// Comando lines:prepare
// ---------------------------------------------------------------------------

test('lines:prepare genera trazo provisional y completa la pareja faltante', function () {
    $stops = makeStops(3);

    $legacy = Line::create(['name' => 'Vieja', 'direction' => 'ida', 'color' => 'abcdef', 'active' => true]);
    $route = $legacy->route()->create(['distance_km' => 5.71, 'available' => true]);
    $route->stops()->sync(\App\Support\LineBuilder::pivotData(collect($stops)->map(fn ($s) => ['id' => $s->id, 'inBanner' => true])->all()));

    $this->artisan('lines:prepare')->assertSuccessful();

    $route->refresh();
    expect($route->path)->toHaveCount(3)
        ->and($route->path[0])->toBe(['lat' => (float) $stops[0]->latitude, 'lng' => (float) $stops[0]->longitude])
        ->and((float) $route->distance_km)->toBe(5.71);   // conserva la distancia ya guardada

    $vuelta = Line::where('name', 'Vieja')->where('direction', 'vuelta')->first();
    expect($vuelta)->not->toBeNull()
        ->and($vuelta->color)->toBe('abcdef')
        ->and($vuelta->route->path)->toBe(array_reverse($route->path))
        ->and($vuelta->route->stops()->orderBy('route_stop.stop_order')->pluck('stops.id')->all())
        ->toBe(array_reverse(collect($stops)->pluck('id')->all()));

    // Idempotente.
    $this->artisan('lines:prepare')->assertSuccessful();
    expect(Line::where('name', 'Vieja')->count())->toBe(2);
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
    $this->actingAs($user)->put("/lines/{$line->id}", ['name' => 'W'])
        ->assertStatus($esperado($puedeEditar));
    $this->actingAs($user)->delete("/lines/{$line->id}")
        ->assertStatus($esperado($puedeDesactivar));
})->with([
    'admin' => ['admin', true, true, true],
    'manager' => ['manager', false, false, false],
    'secretary' => ['secretary', false, false, false],
    'member' => ['member', false, false, false],
]);

test('ver el listado requiere lines.view', function (string $role, int $status) {
    $this->actingAs(lineUser($role))->get('/lines')->assertStatus($status);
})->with([
    'admin' => ['admin', 200],
    'manager' => ['manager', 403],
    'secretary' => ['secretary', 200],
    'member' => ['member', 403],
]);

test('un invitado no puede crear, editar ni desactivar líneas', function () {
    $line = Line::create(['name' => 'Q', 'direction' => 'ida', 'color' => '000', 'active' => true]);

    $this->post('/lines', [])->assertRedirect('/login');
    $this->put("/lines/{$line->id}", [])->assertRedirect('/login');
    $this->delete("/lines/{$line->id}")->assertRedirect('/login');
});
