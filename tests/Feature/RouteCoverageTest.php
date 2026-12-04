<?php

use App\Models\Line;
use App\Models\Stop;
use App\Models\User;
use App\Support\LineBuilder;
use App\Support\RouteCoverage;
use Database\Seeders\RolePermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
});

/** Punto sobre un meridiano: $north metros-grado hacia el norte (1e-5° ≈ 1.1 m), $east en grados. */
function rcPoint(float $lat, float $lng = -65.75): array
{
    return ['lat' => $lat, 'lng' => $lng];
}

function rcStop(int $id, string $name, float $lat, float $lng = -65.75): array
{
    return ['id' => $id, 'name' => $name, 'latitude' => $lat, 'longitude' => $lng];
}

/** Trazo recto oeste-este en la latitud -19.5: así un desplazamiento en latitud es la distancia. */
function rcStraight(): array
{
    return [rcPoint(-19.5, -65.76), rcPoint(-19.5, -65.75), rcPoint(-19.5, -65.74)];
}

describe('RouteCoverage', function () {
    it('no reporta nada si el trazo pasa por las paradas', function () {
        expect(RouteCoverage::check(rcStraight(), [
            rcStop(1, 'A', -19.5, -65.76), rcStop(2, 'B', -19.5, -65.75), rcStop(3, 'C', -19.5, -65.74),
        ]))->toBe([]);
    });

    it('reporta una parada a unos 100 m como lejos, con nombre y distancia', function () {
        $problems = RouteCoverage::check(rcStraight(), [rcStop(7, 'Lejana', -19.5 + 0.0009, -65.755)]);

        expect($problems)->toHaveCount(1)
            ->and($problems[0])->toMatchArray(['stop_id' => 7, 'name' => 'Lejana', 'kind' => 'lejos'])
            ->and($problems[0]['distance_m'])->toBeGreaterThan(95)->toBeLessThan(105);
    });

    it('acepta unos 25 m y rechaza unos 35 m', function () {
        expect(RouteCoverage::check(rcStraight(), [rcStop(1, 'Cerca', -19.5 + 0.000226, -65.755)]))->toBe([])
            ->and(RouteCoverage::check(rcStraight(), [rcStop(1, 'Pasada', -19.5 + 0.000317, -65.755)]))->toHaveCount(1);
    });

    it('detecta paradas fuera de orden, también las contiguas', function (array $order) {
        $stops = [
            rcStop(1, 'A', -19.5, -65.76), rcStop(2, 'B', -19.5, -65.75), rcStop(3, 'C', -19.5, -65.74),
        ];

        $problems = RouteCoverage::check(rcStraight(), array_map(fn ($i) => $stops[$i], $order));

        expect($problems)->not->toBe([])->and(collect($problems)->pluck('kind')->unique()->all())->toBe(['orden']);
    })->with(['invertido' => [[2, 1, 0]], 'intercambio contiguo' => [[0, 2, 1]]]);

    it('una parada mala no hace fallar a las siguientes', function () {
        $problems = RouteCoverage::check(rcStraight(), [
            rcStop(1, 'A', -19.5, -65.76), rcStop(2, 'Mala', -19.6), rcStop(3, 'B', -19.5, -65.75), rcStop(4, 'C', -19.5, -65.74),
        ]);

        expect(array_column($problems, 'name'))->toBe(['Mala']);
    });

    it('admite dos paradas en el mismo segmento y segmentos de longitud 0', function () {
        $path = [rcPoint(-19.5, -65.76), rcPoint(-19.5, -65.76), rcPoint(-19.5, -65.74)];

        expect(RouteCoverage::check($path, [
            rcStop(1, 'A', -19.5, -65.76), rcStop(2, 'B', -19.5, -65.752), rcStop(3, 'C', -19.5, -65.746),
        ]))->toBe([]);
    });
});

// ---------------------------------------------------------------------------
// /lines
// ---------------------------------------------------------------------------

function rcDbStops(int $n = 3): array
{
    return collect(range(1, $n))->map(fn ($i) => Stop::create([
        'name' => "Cobertura $i", 'latitude' => -19.5 - $i / 500, 'longitude' => -65.7 - $i / 500,
    ]))->all();
}

function rcDir(array $stops, ?array $path = null): array
{
    return [
        'path' => $path ?? array_map(fn ($s) => rcPoint((float) $s->latitude, (float) $s->longitude), $stops),
        'stops' => collect($stops)->map(fn ($s, $i) => ['id' => $s->id, 'inBanner' => $i < 5])->all(),
    ];
}

function rcPayload(array $stops, array $over = []): array
{
    return $over + ['name' => 'R', 'color' => '112233', 'ida' => rcDir($stops), 'vuelta' => rcDir(array_reverse($stops))];
}

/** Trazo recto lejos de cualquier parada. */
function rcFar(): array
{
    return [rcPoint(-10, -60), rcPoint(-10.001, -60)];
}

it('crea la línea si el trazo pasa por las paradas', function () {
    $this->actingAs($this->admin)->post('/lines', rcPayload(rcDbStops()))->assertRedirect()->assertSessionHasNoErrors();

    expect(Line::count())->toBe(2);
});

it('rechaza un trazo que no pasa por una parada, en cada sentido, sin crear nada', function (string $dir, string $label) {
    $stops = rcDbStops();
    $payload = rcPayload($stops);
    $payload[$dir]['path'] = array_values(array_filter(
        $payload[$dir]['path'], fn ($p) => $p['lat'] !== (float) $stops[1]->latitude
    ));
    // Un desvío impide que la recta entre las otras dos pase por la parada intermedia.
    array_splice($payload[$dir]['path'], 1, 0, [rcPoint(-19.504, -65.80)]);

    $this->actingAs($this->admin)->post('/lines', $payload)->assertSessionHasErrors("$dir.path");

    expect(session('errors')->first("$dir.path"))->toStartWith("El trazo de $label no pasa por la parada «Cobertura 2» (queda a ")
        ->toEndWith(' m del trazo; máximo 30 m).')
        ->and(Line::count())->toBe(0);
})->with([['ida', 'la ida'], ['vuelta', 'la vuelta']]);

it('rechaza un orden incorrecto', function () {
    $stops = rcDbStops();
    $payload = rcPayload($stops, ['ida' => rcDir($stops, rcDir(array_reverse($stops))['path'])]);

    $this->actingAs($this->admin)->post('/lines', $payload)->assertSessionHasErrors('ida.path');

    expect(session('errors')->first('ida.path'))->toContain('fuera de orden')->and(Line::count())->toBe(0);
});

it('resume los problemas a partir del cuarto', function () {
    $stops = rcDbStops(5);

    $this->actingAs($this->admin)->post('/lines', rcPayload($stops, ['ida' => rcDir($stops, rcFar())]))
        ->assertSessionHasErrors('ida.path');

    $lines = explode("\n", session('errors')->first('ida.path'));
    expect($lines)->toHaveCount(4)->and($lines[3])->toBe('… y 2 más.');
});

it('al editar valida la cobertura solo si llegan trazo y paradas', function () {
    $stops = rcDbStops();
    $this->actingAs($this->admin)->post('/lines', rcPayload($stops));
    $ida = Line::where('direction', 'ida')->sole();

    $this->actingAs($this->admin)->put("/lines/{$ida->id}", ['name' => 'S', 'color' => 'ff0000'])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->put("/lines/{$ida->id}", ['name' => 'S', 'ida' => rcDir($stops, rcFar())])
        ->assertSessionHasErrors('ida.path');

    expect($ida->route->fresh()->path)->toBe(rcDir($stops)['path']);
});

it('lines:prepare genera trazos que pasan la cobertura', function () {
    $stops = rcDbStops();
    $legacy = Line::create(['name' => 'V', 'direction' => 'ida', 'color' => '000', 'active' => true]);
    $route = $legacy->route()->create(['distance_km' => 1, 'available' => true]);
    $route->stops()->sync(LineBuilder::pivotData(array_map(fn ($s) => ['id' => $s->id, 'inBanner' => true], $stops)));

    $this->artisan('lines:prepare')->assertSuccessful();

    expect(RouteCoverage::check($route->fresh()->path, $route->stops()->orderBy('route_stop.stop_order')->get()->toArray()))->toBe([]);
});

it('lines:check-routes lista los sentidos rotos y termina con código 0', function () {
    $stops = rcDbStops();
    $line = Line::create(['name' => 'ROTA', 'direction' => 'ida', 'color' => '000', 'active' => true]);
    LineBuilder::saveDirection($line, rcFar(), rcDir($stops)['stops']);

    $this->artisan('lines:check-routes')
        ->expectsOutputToContain('Cobertura 1 · lejos')
        ->expectsOutputToContain('Con problemas: 1')
        ->assertExitCode(0);
});

it('envía la tolerancia al listado', function () {
    $this->actingAs($this->admin)->get('/lines')
        ->assertInertia(fn (Assert $page) => $page->where('routeToleranceM', RouteCoverage::TOLERANCE_M));
});
