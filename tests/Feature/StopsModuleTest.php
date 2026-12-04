<?php

use App\Models\Line;
use App\Models\Route as LineRoute;
use App\Models\Stop;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    User::where('email', 'like', '%@sindicato.com')->delete();
});

function stUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

function stProps($response): array
{
    return $response->viewData('page')['props'];
}

function stMake(int $n): void
{
    foreach (range(1, $n) as $i) {
        Stop::create(['name' => sprintf('Parada %02d', $i), 'latitude' => -19.5 - $i / 1000, 'longitude' => -65.7 - $i / 1000]);
    }
}

/** Línea (ida/vuelta) con la ruta de cada sentido pasando por las paradas indicadas, en orden. */
function stLine(string $name, array $directions, bool $active = true, string $color = '0ea5e9'): void
{
    $rows = [];
    foreach ($directions as $direction => $stops) {
        $rows[$direction] = $line = Line::create(['name' => $name, 'direction' => $direction, 'color' => $color, 'active' => $active]);
        $route = LineRoute::create(['line_id' => $line->id, 'distance_km' => 1, 'path' => [], 'available' => true]);
        $total = count($stops);
        foreach (array_values($stops) as $i => $stop) {
            $route->stops()->attach($stop->id, [
                'stop_order' => $i + 1,
                'stop_type'  => $i === 0 ? 'origen' : ($i === $total - 1 ? 'destino' : 'intermedio'),
                'on_sign'    => $i === 1,
            ]);
        }
    }

    if (count($rows) === 2) {
        \App\Support\LinePairing::link($rows['ida'], $rows['vuelta']);
    }
}

function stPayload(array $over = []): array
{
    return $over + ['name' => 'Plaza 10 de Noviembre', 'latitude' => -19.58912, 'longitude' => -65.75282];
}

// ---------------------------------------------------------------------------
describe('paginación y búsqueda', function () {
    it('pagina de a 10 ordenado por nombre', function () {
        stMake(25);
        $admin = stUser('admin');

        $p1 = stProps($this->actingAs($admin)->get('/stops'))['stops'];
        $p2 = stProps($this->actingAs($admin)->get('/stops?page=2'))['stops'];
        $p3 = stProps($this->actingAs($admin)->get('/stops?page=3'))['stops'];

        expect($p1['data'])->toHaveCount(10)->and($p2['data'])->toHaveCount(10)->and($p3['data'])->toHaveCount(5)
            ->and($p1['total'])->toBe(25)
            ->and($p1['data'][0]['name'])->toBe('Parada 01')
            ->and($p3['data'][4]['name'])->toBe('Parada 25');
    });

    it('filtra por nombre sin distinguir mayúsculas ni tildes y conserva q al paginar', function () {
        stMake(12);
        Stop::create(['name' => 'Avenida Américas', 'latitude' => -19.5, 'longitude' => -65.7]);
        $admin = stUser('admin');

        $found = stProps($this->actingAs($admin)->get('/stops?q=AMERICAS'))['stops'];
        expect($found['data'])->toHaveCount(1)->and($found['data'][0]['name'])->toBe('Avenida Américas');

        $page = stProps($this->actingAs($admin)->get('/stops?q=parada'))['stops'];
        expect($page['total'])->toBe(12)->and($page['next_page_url'])->toContain('q=parada');
    });

    it('una página fuera de rango no rompe: vuelve a la última válida', function () {
        stMake(25);

        $this->actingAs(stUser('admin'))->get('/stops?page=99')
            ->assertRedirect(route('stops.index', ['page' => 3]));
    });

    it('rechaza una búsqueda demasiado larga', function () {
        $this->actingAs(stUser('admin'))->get('/stops?q='.str_repeat('a', 101))->assertSessionHasErrors('q');
    });
});

// ---------------------------------------------------------------------------
describe('líneas de cada parada', function () {
    it('agrupa por nombre de línea con sentidos y posiciones', function () {
        [$s1, $s2, $s3, $s4] = collect(range(1, 4))
            ->map(fn ($i) => Stop::create(['name' => "S$i", 'latitude' => -19.5, 'longitude' => -65.7]))->all();
        $solo = Stop::create(['name' => 'Sin uso', 'latitude' => -19.6, 'longitude' => -65.8]);

        stLine('A', ['ida' => [$s1, $s2, $s3], 'vuelta' => [$s3, $s2, $s1]], true, '112233');
        stLine('B', ['ida' => [$s4, $s2]], false, 'ff0000');

        $rows = collect(stProps($this->actingAs(stUser('admin'))->get('/stops'))['stops']['data'])->keyBy('name');

        $lines = collect($rows['S2']['lines'])->keyBy('label');
        expect($lines)->toHaveCount(2)
            ->and($lines['A']['color'])->toBe('112233')
            ->and($lines['A']['active'])->toBeTrue()
            ->and($lines['A']['directions'])->toBe([
                ['direction' => 'ida', 'stop_order' => 2, 'stops_total' => 3, 'stop_type' => 'intermedio', 'on_sign' => true],
                ['direction' => 'vuelta', 'stop_order' => 2, 'stops_total' => 3, 'stop_type' => 'intermedio', 'on_sign' => true],
            ])
            ->and($lines['B']['active'])->toBeFalse()
            ->and($lines['B']['directions'])->toBe([
                ['direction' => 'ida', 'stop_order' => 2, 'stops_total' => 2, 'stop_type' => 'destino', 'on_sign' => true],
            ]);

        expect($rows['Sin uso']['lines'])->toBe([]);
    });

    it('no hace N+1: las consultas no crecen con el número de paradas', function () {
        $admin = stUser('admin');
        $this->actingAs($admin)->get('/stops')->assertOk();   // calienta la caché de permisos
        $count = function () use ($admin) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($admin)->get('/stops')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        foreach (range(1, 10) as $i) {
            $stops[] = Stop::create(['name' => "P$i", 'latitude' => -19.5, 'longitude' => -65.7]);
        }
        stLine('A', ['ida' => $stops, 'vuelta' => array_reverse($stops)]);
        $with10 = $count();

        foreach (range(11, 50) as $i) {
            $stops[] = Stop::create(['name' => "P$i", 'latitude' => -19.5, 'longitude' => -65.7]);
        }
        stLine('B', ['ida' => $stops]);
        $with50 = $count();

        expect($with50)->toBe($with10);
    });

    it('sin lines.view las líneas vienen vacías', function () {
        $user = User::factory()->create()->givePermissionTo('stops.view');
        $stop = Stop::create(['name' => 'S1', 'latitude' => -19.5, 'longitude' => -65.7]);
        stLine('A', ['ida' => [$stop, Stop::create(['name' => 'S2', 'latitude' => -19.5, 'longitude' => -65.7])]]);

        $rows = stProps($this->actingAs($user)->get('/stops'))['stops']['data'];

        expect($rows[0]['lines'])->toBe([]);
    });

    it('solo expone los campos descritos', function () {
        $stop = Stop::create(['name' => 'S1', 'latitude' => -19.5, 'longitude' => -65.7]);
        stLine('A', ['ida' => [$stop, Stop::create(['name' => 'S2', 'latitude' => -19.5, 'longitude' => -65.7])]], false);

        $row = stProps($this->actingAs(stUser('admin'))->get('/stops'))['stops']['data'][0];
        $line = $row['lines'][0];

        expect(array_keys($row))->toBe(['id', 'name', 'latitude', 'longitude', 'created_at', 'lines'])
            ->and(array_keys($line))->toBe(['id', 'label', 'color', 'active', 'directions'])
            ->and(array_keys($line['directions'][0]))->toBe(['direction', 'stop_order', 'stops_total', 'stop_type', 'on_sign']);
    });
});

// ---------------------------------------------------------------------------
describe('crear y editar', function () {
    it('crea una parada y redirige al listado', function () {
        $this->actingAs(stUser('admin'))->post('/stops', stPayload(['name'  => '  Plaza   Central  ']))
            ->assertRedirect(route('stops.index'))
            ->assertSessionHas('success', 'Parada registrada correctamente.');

        expect(Stop::first()->name)->toBe('Plaza Central');
    });

    it('rechaza nombres duplicados aunque cambien mayúsculas o espacios', function (string $name) {
        Stop::create(['name' => 'Plaza Central', 'latitude' => -19.5, 'longitude' => -65.7]);

        $this->actingAs(stUser('admin'))->post('/stops', stPayload(['name' => $name]))
            ->assertSessionHasErrors(['name' => 'Ya existe una parada con ese nombre.']);

        expect(Stop::count())->toBe(1);
    })->with(['igual' => 'Plaza Central', 'mayúsculas' => 'PLAZA CENTRAL', 'espacios' => '  plaza   central ']);

    it('acepta 60 caracteres y rechaza 61', function () {
        $admin = stUser('admin');

        $this->actingAs($admin)->post('/stops', stPayload(['name' => str_repeat('a', 60)]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/stops', stPayload(['name' => str_repeat('b', 61)]))
            ->assertSessionHasErrors('name');

        expect(Stop::count())->toBe(1);
    });

    it('valida las coordenadas dentro de Bolivia', function (array $over, string $field) {
        $this->actingAs(stUser('admin'))->post('/stops', stPayload($over))->assertSessionHasErrors($field);
        expect(Stop::count())->toBe(0);
    })->with([
        'latitud al norte'   => [['latitude' => 40.4], 'latitude'],
        'latitud al sur'     => [['latitude' => -30.0], 'latitude'],
        'longitud al este'   => [['longitude' => -3.7], 'longitude'],
        'longitud al oeste'  => [['longitude' => -75.0], 'longitude'],
        'latitud no numérica' => [['latitude' => 'abc'], 'latitude'],
        'longitud vacía'     => [['longitude' => null], 'longitude'],
    ]);

    it('el mensaje de coordenadas fuera de Bolivia está en español', function () {
        $this->actingAs(stUser('admin'))->post('/stops', stPayload(['latitude' => 40]))
            ->assertSessionHasErrors(['latitude' => 'La ubicación debe estar dentro de Bolivia.']);
    });

    it('editar con su propio nombre es válido y conserva página y búsqueda', function () {
        $stop = Stop::create(['name' => 'Plaza Central', 'latitude' => -19.5, 'longitude' => -65.7]);
        $other = Stop::create(['name' => 'Otra', 'latitude' => -19.5, 'longitude' => -65.7]);
        $admin = stUser('admin');

        $back = url('/stops?q=pla&page=2');

        $this->actingAs($admin)->from($back)
            ->put("/stops/{$stop->id}", stPayload(['name' => 'PLAZA central', 'latitude' => -19.6]))
            ->assertRedirect($back)
            ->assertSessionHas('success', 'Parada actualizada correctamente.');

        expect($stop->fresh()->name)->toBe('PLAZA central');

        // Pero no puede tomar el nombre de otra parada.
        $this->actingAs($admin)->put("/stops/{$stop->id}", stPayload(['name' => 'otra']))
            ->assertSessionHasErrors('name');
        expect($other->fresh()->name)->toBe('Otra');
    });

    it('la migración conserva el índice único del nombre', function () {
        $unique = collect(Schema::getIndexes('stops'))->first(fn ($i) => $i['unique'] && $i['columns'] === ['name']);

        expect($unique)->not->toBeNull();
    });
});

// ---------------------------------------------------------------------------
describe('permisos', function () {
    it('el admin lista, crea y edita', function () {
        $admin = stUser('admin');
        $stop = Stop::create(['name' => 'S1', 'latitude' => -19.5, 'longitude' => -65.7]);

        $this->actingAs($admin)->get('/stops')->assertOk();
        $this->actingAs($admin)->post('/stops', stPayload())->assertRedirect();
        $this->actingAs($admin)->put("/stops/{$stop->id}", stPayload(['name' => 'S1b']))->assertRedirect();
    });

    it('el secretario ve el listado pero no crea ni edita', function () {
        $user = stUser('secretary');
        $stop = Stop::create(['name' => 'S1', 'latitude' => -19.5, 'longitude' => -65.7]);

        $this->actingAs($user)->get('/stops')->assertOk();
        $this->actingAs($user)->post('/stops', stPayload())->assertForbidden();
        $this->actingAs($user)->put("/stops/{$stop->id}", stPayload(['name' => 'X']))->assertForbidden();

        expect($stop->fresh()->name)->toBe('S1')->and(Stop::count())->toBe(1);
    });

    it('el secretario (solo lectura) también ve las líneas de cada parada', function () {
        $stop = Stop::create(['name' => 'S1', 'latitude' => -19.5, 'longitude' => -65.7]);
        stLine('A', ['ida' => [$stop, Stop::create(['name' => 'S2', 'latitude' => -19.5, 'longitude' => -65.7])]]);

        $rows = stProps($this->actingAs(stUser('secretary'))->get('/stops'))['stops']['data'];

        expect($rows[0]['lines'])->toHaveCount(1)->and($rows[0]['lines'][0]['label'])->toBe('A');
    });

    it('el gerente y el afiliado reciben 403 y sin sesión redirige al login', function () {
        $this->actingAs(stUser('manager'))->get('/stops')->assertForbidden();
        $this->actingAs(stUser('member'))->get('/stops')->assertForbidden();

        auth()->logout();
        $this->get('/stops')->assertRedirect('/login');
    });
});
