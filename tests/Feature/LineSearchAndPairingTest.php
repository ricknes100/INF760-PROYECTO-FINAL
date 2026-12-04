<?php

use App\Models\Line;
use App\Models\Stop;
use App\Models\User;
use App\Support\LineBuilder;
use App\Support\LinePairing;
use App\Support\LineSearch;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\TestDataSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Helpers/assignments.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
});

function lsLine(string $ida, string $vuelta, array $stops = [], array $attrs = []): Line
{
    $rows = [];
    foreach (['ida' => $ida, 'vuelta' => $vuelta] as $direction => $name) {
        $rows[$direction] = Line::create($attrs + ['name' => $name, 'direction' => $direction, 'color' => '0ea5e9', 'active' => true]);
        if ($stops) {
            LineBuilder::saveDirection(
                $rows[$direction],
                collect($stops)->map(fn ($s) => ['lat' => (float) $s->latitude, 'lng' => (float) $s->longitude])->all(),
                collect($stops)->map(fn ($s) => ['id' => $s->id, 'inBanner' => true])->all()
            );
        }
    }
    LinePairing::link($rows['ida'], $rows['vuelta']);

    return $rows['ida']->fresh();
}

function lsLoose(string $name, string $direction, array $attrs = []): Line
{
    return Line::create($attrs + ['name' => $name, 'direction' => $direction, 'color' => '000', 'active' => true]);
}

/** Etiquetas devueltas por el listado con esos parámetros. */
function lsSearch($test, array $query): array
{
    $props = $test->actingAs($test->admin)->get('/lines?'.http_build_query($query))->viewData('page')['props'];

    return collect($props['lines']['data'])->pluck('label')->all();
}

describe('buscador por identificador', function () {
    beforeEach(function () {
        $stops = [
            Stop::create(['name' => 'Plaza América', 'latitude' => -19.5, 'longitude' => -65.7]),
            Stop::create(['name' => 'Avenida', 'latitude' => -19.6, 'longitude' => -65.8]),
        ];
        $this->stop = $stops[0];
        lsLine('A', 'A');
        lsLine('BA', 'BA', $stops);       // solo contiene la A; sus paradas tienen "a"
        lsLine('ALTO', 'ALTO');
        lsLine('X', 'B');
    });

    it('trata igual "A", "a", "Línea A", "linea a", "l. a" y "LÍNEAS A"', function (string $q) {
        expect(lsSearch($this, ['q' => $q]))->toBe(['A']);
    })->with(['A', 'a', ' Línea A ', 'linea a', 'l. a', 'l.A', 'LÍNEAS A']);

    it('encuentra la línea por cualquiera de sus identificadores', function (string $q) {
        expect(lsSearch($this, ['q' => $q]))->toBe(['X/B']);
    })->with(['X', 'b', 'X/B', 'x, b', 'línea x/b']);

    it('"lin", "línea" o "l." solos', function () {
        expect(lsSearch($this, ['q' => 'línea']))->toHaveCount(4)
            ->and(lsSearch($this, ['q' => 'l.']))->toHaveCount(4)
            ->and(lsSearch($this, ['q' => ' / , ']))->toHaveCount(4)
            // "lin" no es una palabra ignorada: es un término, y ningún identificador empieza así.
            ->and(lsSearch($this, ['q' => 'lin']))->toBe([]);
    });

    it('el prefijo no continúa una palabra, pero sí los datos antiguos con números', function () {
        expect(LineSearch::matches('A2', 'a'))->toBeTrue()
            ->and(LineSearch::matches('ALTO', 'a'))->toBeFalse()
            ->and(LineSearch::matches('BA', 'a'))->toBeFalse()
            ->and(LineSearch::matches('170', '17'))->toBeTrue()
            ->and(LineSearch::matches('170', '70'))->toBeFalse();
    });

    it('el filtro de parada sigue funcionando y los nombres de paradas no cuentan en q', function () {
        expect(lsSearch($this, ['stop' => $this->stop->id]))->toBe(['BA'])
            ->and(lsSearch($this, ['q' => 'plaza']))->toBe([]);
    });

    it('combina con estado, asignados y orden', function () {
        Line::where('name', 'B')->first()->pair->update(['active' => false]);
        Line::where('name', 'B')->first()->update(['active' => false]);

        expect(lsSearch($this, ['q' => 'a x', 'sort' => 'name_desc']))->toBe(['X/B', 'A'])
            ->and(lsSearch($this, ['q' => 'a x', 'status' => 'activa']))->toBe(['A'])
            ->and(lsSearch($this, ['q' => 'a x', 'status' => 'inactiva']))->toBe(['X/B'])
            ->and(lsSearch($this, ['q' => 'a x', 'assigned' => 'con']))->toBe([])
            ->and(lsSearch($this, ['q' => 'a x', 'assigned' => 'sin']))->toBe(['A', 'X/B']);
    });

    it('la paginación conserva q y las consultas no crecen con las líneas', function () {
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            lsSearch($this, ['q' => 'a']);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        lsSearch($this, ['q' => 'a']);   // calienta la caché de permisos
        $before = $count();

        foreach (range('C', 'O') as $letter) {
            lsLine("A-$letter", "A-$letter");
        }
        $props = $this->actingAs($this->admin)->get('/lines?q=a')->viewData('page')['props'];

        expect($props['lines']['total'])->toBe(14)->and($props['lines']['data'])->toHaveCount(12)
            ->and($props['lines']['next_page_url'])->toContain('q=a')
            ->and($count())->toBe($before);
    });
});

describe('lines:pair manual y lines:check', function () {
    it('une dos filas sueltas, manda la ida y es idempotente', function () {
        $x = lsLoose('X', 'ida', ['color' => 'ff0000']);
        $b = lsLoose('B', 'vuelta', ['active' => false]);

        $this->artisan('lines:pair', ['--ida' => 'x', '--vuelta' => 'B'])->expectsOutputToContain('Unidas: X/B')->assertSuccessful();
        expect($x->fresh()->pair_id)->toBe($b->id)->and($b->fresh()->pair_id)->toBe($x->id)
            ->and($b->fresh()->color)->toBe('ff0000')->and($b->fresh()->active)->toBeTrue();

        $this->artisan('lines:pair', ['--ida' => 'X', '--vuelta' => '#'.$b->id])->expectsOutputToContain('ya estaban unidas')->assertSuccessful();
        $this->artisan('lines:check')->assertSuccessful();
    });

    it('con --dry-run no guarda', function () {
        $x = lsLoose('X', 'ida');
        lsLoose('B', 'vuelta');

        $this->artisan('lines:pair', ['--ida' => 'X', '--vuelta' => 'B', '--dry-run' => true])->assertSuccessful();
        expect($x->fresh()->pair_id)->toBeNull();
    });

    it('rechaza filas emparejadas, del mismo sentido o con identificadores de otra línea', function () {
        lsLine('M', 'P');
        lsLoose('X', 'ida');
        lsLoose('Y', 'ida');
        lsLoose('Z', 'vuelta');
        DB::table('lines')->insert(['name' => 'm', 'direction' => 'ida', 'color' => '000', 'active' => true]);   // dato antiguo repetido

        $fails = fn (string $ida, string $vuelta, string $text) => $this->artisan('lines:pair', ['--ida' => $ida, '--vuelta' => $vuelta])
            ->expectsOutputToContain($text)->assertFailed();

        $fails('X', 'P', 'ya pertenece a la línea M/P');
        $fails('X', 'Y', 'no es una vuelta');
        $fails((string) Line::where('name', 'm')->value('id'), 'Z', 'ya pertenece a la línea M/P');
        expect(Line::whereNotNull('pair_id')->count())->toBe(2);
    });

    it('lines:check detecta un identificador en dos líneas, formato y filas sin pareja', function () {
        lsLine('A', 'E');
        $other = lsLine('C', 'D');
        DB::table('lines')->where('id', $other->id)->update(['name' => 'A', 'direction' => 'vuelta']);
        lsLoose('170', 'ida');

        $this->artisan('lines:check')
            ->expectsOutputToContain('Identificador en más de una línea: A')
            ->expectsOutputToContain('Mismo sentido en la pareja')
            ->expectsOutputToContain('Formato inválido: #')
            ->expectsOutputToContain('Sin pareja')
            ->assertFailed();
    });

    it('la pantalla ofrece unificar solo con filas sueltas y lines.edit', function () {
        $loose = fn (User $u) => $this->actingAs($u)->get('/lines')->viewData('page')['props']['loose'];
        $secretary = User::factory()->create()->assignRole('secretary');
        expect($loose($this->admin))->toBe(['ida' => [], 'vuelta' => []]);

        $x = lsLoose('X', 'ida');
        $b = lsLoose('B', 'vuelta');
        expect($loose($this->admin)['ida'])->toBe([['id' => $x->id, 'name' => 'X']])->and($loose($secretary))->toBeNull();

        $data = ['ida' => $x->id, 'vuelta' => $b->id];
        $this->actingAs($secretary)->post('/lines/pair', $data)->assertForbidden();
        $this->actingAs($this->admin)->post('/lines/pair', ['ida' => $b->id, 'vuelta' => $x->id])->assertSessionHasErrors(['ida', 'vuelta']);
        $this->actingAs($this->admin)->post('/lines/pair', $data)->assertSessionHasNoErrors();
        expect($x->fresh()->label)->toBe('X/B');
    });
});

it('rechaza identificadores con números o guion', function (string $name) {
    $this->actingAs($this->admin)->post('/lines', ['mode' => 'same', 'name' => $name])
        ->assertSessionHasErrors(['name' => 'El identificador solo admite letras (sin números, espacios ni símbolos).']);
})->with(['170', 'A2', 'A-B']);

it('el cartel y el PDF reciben el identificador de cada sentido y el archivo usa guion', function () {
    $line = lsLine('X', 'B');
    $data = \App\Http\Controllers\LineReportController::data($line, $this->admin);
    $html = view('pdf.line', $data)->render();

    expect($html)->toContain('Reporte de línea X/B')->toContain('Ida · X')->toContain('Vuelta · B')
        ->and(\App\Http\Controllers\LineReportController::filename('X/B', '2026-12-02'))->toBe('linea-X-B-2026-12-02.pdf');
});

it('TestDataSeeder crea J, X/B y M/P válidas, es repetible y no toca líneas ajenas', function () {
    $this->app['env'] = 'local';
    \Illuminate\Support\Facades\Storage::fake('local');
    lsLine('Q', 'Z');   // ocupa Q: la línea de ejemplo Q se omite

    $this->seed(TestDataSeeder::class);
    $this->seed(TestDataSeeder::class);

    expect(Line::representatives()->with('pair')->get()->pluck('label')->sort()->values()->all())->toBe(['J', 'M/P', 'Q/Z', 'X/B']);
    $this->artisan('lines:check')->assertSuccessful();
});
