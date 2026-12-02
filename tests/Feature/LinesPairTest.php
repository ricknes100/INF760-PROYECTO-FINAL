<?php

use App\Http\Controllers\LineReportController;
use App\Models\Assignment;
use App\Models\Line;
use App\Models\Route as LineRoute;
use App\Models\Stop;
use App\Models\User;
use App\Support\LineBuilder;
use App\Support\LinePairing;
use App\Support\LineView;
use App\Support\RouteDiagram;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Helpers/assignments.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    User::where('email', 'like', '%@sindicato.com')->delete();
});

function lpUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

function lpProps($response): array
{
    return $response->viewData('page')['props'];
}

/** Línea completa (ida + vuelta enlazadas); con $stops crea ruta, trazo y paradas de cada sentido. */
function lpLine(string $name, array $stops = [], array $attrs = []): Line
{
    $rows = [];
    foreach (['ida', 'vuelta'] as $direction) {
        $rows[$direction] = Line::create(array_merge(['name' => $name, 'direction' => $direction, 'color' => '0ea5e9', 'active' => true], $attrs));

        if ($stops) {
            $ordered = $direction === 'ida' ? $stops : array_reverse($stops);
            LineBuilder::saveDirection(
                $rows[$direction],
                collect($ordered)->map(fn ($s) => ['lat' => (float) $s->latitude, 'lng' => (float) $s->longitude])->all(),
                collect($ordered)->map(fn ($s, $i) => ['id' => $s->id, 'inBanner' => true])->all()
            );
        }
    }
    LinePairing::link($rows['ida'], $rows['vuelta']);

    return $rows['ida']->fresh();
}

function lpStops(int $n): array
{
    return collect(range(1, $n))->map(fn ($i) => Stop::create([
        'name' => "Parada $i", 'latitude' => -19.5 - $i / 500, 'longitude' => -65.7 - $i / 500,
    ]))->all();
}

function lpPayload(array $stops, array $over = []): array
{
    $dir = fn ($list) => [
        'path'  => collect($list)->map(fn ($s) => ['lat' => (float) $s->latitude, 'lng' => (float) $s->longitude])->all(),
        'stops' => collect($list)->map(fn ($s) => ['id' => $s->id, 'inBanner' => true])->all(),
    ];

    return $over + ['name' => 'Nueva', 'color' => '112233', 'ida' => $dir($stops), 'vuelta' => $dir(array_reverse($stops))];
}

// ---------------------------------------------------------------------------
describe('relación 1:1 ida/vuelta', function () {
    it('crear una línea crea dos filas con pair_id cruzados', function () {
        $this->actingAs(lpUser('admin'))->post('/lines', lpPayload(lpStops(3)))->assertRedirect(route('lines.index'));

        $ida = Line::where('name', 'NUEVA')->where('direction', 'ida')->first();
        $vuelta = Line::where('name', 'NUEVA')->where('direction', 'vuelta')->first();

        expect(Line::where('name', 'NUEVA')->count())->toBe(2)
            ->and($ida->pair_id)->toBe($vuelta->id)
            ->and($vuelta->pair_id)->toBe($ida->id)
            ->and($ida->counterpart()->is($vuelta))->toBeTrue()
            ->and($ida->partner()->is($vuelta))->toBeTrue()
            ->and($vuelta->representative()->is($ida))->toBeTrue()
            ->and($ida->isIda())->toBeTrue()->and($vuelta->isVuelta())->toBeTrue();
    });

    it('no se puede enlazar dos filas del mismo sentido', function () {
        $a = Line::create(['name' => 'X', 'direction' => 'ida', 'color' => '000', 'active' => true]);
        $b = Line::create(['name' => 'Y', 'direction' => 'ida', 'color' => '000', 'active' => true]);

        expect(fn () => LinePairing::link($a, $b))->toThrow(InvalidArgumentException::class);

        $a->pair_id = $b->id;   // por el modelo tampoco
        expect(fn () => $a->save())->toThrow(LogicException::class);
        expect($b->fresh()->pair_id)->toBeNull();
    });

    it('el índice único impide que dos filas apunten a la misma pareja', function () {
        $pair = lpLine('A');
        $other = Line::create(['name' => 'Z', 'direction' => 'vuelta', 'color' => '000', 'active' => true]);

        expect(fn () => DB::table('lines')->where('id', $other->id)->update(['pair_id' => $pair->pair_id]))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('la aplicación no puede quitar ni cambiar pair_id', function () {
        $ida = lpLine('A');

        $ida->pair_id = null;
        expect(fn () => $ida->save())->toThrow(LogicException::class);

        $ida = $ida->fresh();
        $ida->direction = 'vuelta';
        expect(fn () => $ida->save())->toThrow(LogicException::class);

        expect($ida->fresh()->pair_id)->not->toBeNull();
    });

    it('renombrar, recolorear, desactivar y activar actualizan las dos filas', function () {
        $stops = lpStops(3);
        $ida = lpLine('A', $stops);
        $admin = lpUser('admin');

        $this->actingAs($admin)->put("/lines/{$ida->id}", ['name' => 'Alfa', 'color' => 'ff0000'])->assertRedirect();
        expect(Line::pluck('name')->unique()->all())->toBe(['ALFA'])
            ->and(Line::pluck('color')->unique()->all())->toBe(['ff0000']);

        $this->actingAs($admin)->delete("/lines/{$ida->id}")->assertRedirect();
        expect(Line::where('active', true)->count())->toBe(0);

        $this->actingAs($admin)->put("/lines/{$ida->id}", ['name' => 'Alfa', 'active' => true])->assertRedirect();
        expect(Line::where('active', true)->count())->toBe(2);

        // También se puede editar desde la fila de vuelta.
        $this->actingAs($admin)->put("/lines/{$ida->pair_id}", ['name' => 'Beta'])->assertRedirect();
        expect(Line::pluck('name')->unique()->all())->toBe(['BETA']);
    });

    it('rechaza el nombre duplicado aunque cambien mayúsculas o espacios', function (string $name) {
        lpLine('Norte');

        $this->actingAs(lpUser('admin'))->post('/lines', lpPayload(lpStops(2), ['name' => $name]))
            ->assertSessionHasErrors(['name' => 'El identificador NORTE ya está en uso.']);

        expect(Line::count())->toBe(2);
    })->with(['igual' => 'Norte', 'mayúsculas' => 'NORTE', 'espacios' => '  norte  ']);

    it('editar permite cambiar mayúsculas del propio nombre pero no tomar el de otra línea', function () {
        $a = lpLine('Norte');
        lpLine('Sur');
        $admin = lpUser('admin');

        $this->actingAs($admin)->put("/lines/{$a->id}", ['name' => 'NORTE'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put("/lines/{$a->id}", ['name' => ' sur '])->assertSessionHasErrors('name');
    });

    it('editar y desactivar conservan la página y los filtros (back)', function () {
        $a = lpLine('Norte');
        $back = url('/lines?q=nor&page=2');

        $this->actingAs(lpUser('admin'))->from($back)->put("/lines/{$a->id}", ['name' => 'Norte'])->assertRedirect($back);
        $this->actingAs(lpUser('admin'))->from($back)->delete("/lines/{$a->id}")->assertRedirect($back);
    });
});

// ---------------------------------------------------------------------------
describe('comando lines:pair', function () {
    it('une las líneas existentes, es idempotente y reporta las sin pareja', function () {
        foreach (['ida', 'vuelta'] as $d) {
            Line::create(['name' => 'A', 'direction' => $d, 'color' => '000', 'active' => true]);
        }
        Line::create(['name' => 'Solo', 'direction' => 'ida', 'color' => '000', 'active' => true]);

        $this->artisan('lines:pair')
            ->expectsOutputToContain('Líneas enlazadas ahora: 1')
            ->expectsOutputToContain('Sin pareja: Solo')
            ->assertSuccessful();

        $a = Line::where('name', 'A')->where('direction', 'ida')->first();
        expect($a->pair->direction)->toBe('vuelta')->and($a->pair->pair_id)->toBe($a->id)
            ->and(Line::where('name', 'Solo')->first()->pair_id)->toBeNull();

        $this->artisan('lines:pair')->expectsOutputToContain('Líneas enlazadas ahora: 0; ya enlazadas: 1')->assertSuccessful();
    });

    it('--dry-run no guarda y --complete crea la dirección faltante', function () {
        foreach (['ida', 'vuelta'] as $d) {
            Line::create(['name' => 'A', 'direction' => $d, 'color' => '000', 'active' => true]);
        }
        $this->artisan('lines:pair', ['--dry-run' => true])->assertSuccessful();
        expect(Line::whereNotNull('pair_id')->count())->toBe(0);

        $stops = lpStops(3);
        $solo = Line::create(['name' => 'Solo', 'direction' => 'ida', 'color' => '000', 'active' => true]);
        LineBuilder::saveDirection($solo, [['lat' => -19.5, 'lng' => -65.7], ['lat' => -19.6, 'lng' => -65.8]],
            collect($stops)->map(fn ($s) => ['id' => $s->id, 'inBanner' => true])->all());

        $this->artisan('lines:pair', ['--complete' => true])->assertSuccessful();

        $solo = $solo->fresh();
        expect($solo->pair_id)->not->toBeNull()->and($solo->pair->direction)->toBe('vuelta')
            ->and(Line::whereNull('pair_id')->count())->toBe(0);
    });

    it('la migración deja enlazadas las líneas con ida y vuelta (relleno seguro)', function () {
        foreach (['ida', 'vuelta'] as $d) {
            Line::create(['name' => 'M', 'direction' => $d, 'color' => '000', 'active' => true]);
        }
        $report = LinePairing::backfill();

        expect($report['linked'])->toBe(['M'])->and($report['duplicates'])->toBe([])->and($report['same_direction'])->toBe([]);
    });
});

// ---------------------------------------------------------------------------
describe('una línea nunca aparece como filas sueltas', function () {
    it('el listado devuelve una tarjeta por línea con sus dos sentidos', function () {
        $stops = lpStops(3);
        lpLine('A', $stops);
        lpLine('B', $stops);

        $props = lpProps($this->actingAs(lpUser('admin'))->get('/lines'));
        $cards = $props['lines']['data'];

        expect($cards)->toHaveCount(2)->and($props['lines']['total'])->toBe(2)
            ->and(collect($cards)->pluck('name')->all())->toBe(['A', 'B'])
            ->and($cards[0]['directions']['ida']['stops'])->toHaveCount(3)
            ->and($cards[0]['directions']['vuelta']['stops'][0]['name'])->toBe('Parada 3');
    });

    it('los chips de una parada agrupan ida y vuelta como una sola línea', function () {
        $stops = lpStops(3);
        lpLine('A', $stops);

        $rows = collect(lpProps($this->actingAs(lpUser('admin'))->get('/stops'))['stops']['data']);

        expect($rows->first()['lines'])->toHaveCount(1)
            ->and($rows->first()['lines'][0]['directions'])->toHaveCount(2);
    });

    it('la asignación sigue siendo por línea completa con el representante "ida"', function () {
        lpLine('A');
        lpLine('B');
        $m = makeEligibleMember();

        $groups = app(\App\Support\AssignmentGenerator::class)->lineGroups();
        $idas = Line::where('direction', 'ida')->pluck('id')->sort()->values()->all();

        expect($groups[0])->toBe($idas)
            ->and(collect($groups[1])->unique()->sort()->values()->all())->toBe($idas);
    });
});

// ---------------------------------------------------------------------------
describe('cartel', function () {
    it('LineView entrega 5 paradas de cartel por sentido en orden', function () {
        $stops = lpStops(8);
        $ida = Line::create(['name' => 'C', 'direction' => 'ida', 'color' => '000', 'active' => true]);
        $vuelta = Line::create(['name' => 'C', 'direction' => 'vuelta', 'color' => '000', 'active' => true]);
        LinePairing::link($ida, $vuelta);

        $mark = [1, 2, 4, 6, 8];   // posiciones marcadas en el cartel (exactamente 5)
        $make = fn ($list) => collect($list)->map(fn ($s, $i) => ['id' => $s->id, 'inBanner' => in_array($i + 1, $mark)])->all();
        $path = [['lat' => -19.5, 'lng' => -65.7], ['lat' => -19.6, 'lng' => -65.8]];
        LineBuilder::saveDirection($ida, $path, $make($stops));
        LineBuilder::saveDirection($vuelta, $path, $make(array_reverse($stops)));

        $dirs = LineView::directions(LineView::load($ida));

        foreach (['ida', 'vuelta'] as $d) {
            expect(collect($dirs[$d]['sign'])->pluck('order')->all())->toBe($mark);
        }
        expect($dirs['ida']['sign'][0]['name'])->toBe('Parada 1')->and($dirs['vuelta']['sign'][0]['name'])->toBe('Parada 8');
    });

    it('con menos de 5 paradas el cartel las muestra todas', function () {
        $line = lpLine('D', lpStops(3));
        $dirs = LineView::directions(LineView::load($line));

        expect($dirs['ida']['sign'])->toHaveCount(3)->and($dirs['vuelta']['sign'])->toHaveCount(3);
    });
});

// ---------------------------------------------------------------------------
describe('reporte PDF', function () {
    it('admin, gerente y secretario reciben un PDF en línea', function (string $role) {
        $line = lpLine('A', lpStops(3));

        $response = $this->actingAs(lpUser($role))->get("/lines/{$line->id}/report");

        $response->assertOk();
        expect($response->headers->get('content-type'))->toContain('application/pdf')
            ->and($response->headers->get('content-disposition'))->toContain('inline')
            ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
    })->with(['admin', 'manager', 'secretary']);

    it('el afiliado recibe 403 y sin sesión va al login', function () {
        $line = lpLine('A');

        $this->actingAs(lpUser('member'))->get("/lines/{$line->id}/report")->assertForbidden();

        auth()->logout();
        $this->get("/lines/{$line->id}/report")->assertRedirect('/login');
    });

    it('?download=1 descarga con el nombre linea-A-AAAA-MM-DD.pdf', function () {
        $line = lpLine('A', lpStops(3));
        $date = now()->setTimezone('America/La_Paz')->format('Y-m-d');

        $response = $this->actingAs(lpUser('admin'))->get("/lines/{$line->id}/report?download=1");

        $response->assertOk();
        expect($response->headers->get('content-disposition'))->toContain('attachment')->toContain("linea-A-$date.pdf");
    });

    it('el nombre del archivo se reduce a caracteres seguros', function () {
        expect(LineReportController::filename('Ñandú / 3', '2026-12-02'))->toBe('linea-Nandu-3-2026-12-02.pdf')
            ->and(LineReportController::filename('///', '2026-12-02'))->toBe('linea-sin-nombre-2026-12-02.pdf');
    });

    it('la vista incluye nombre, estado, paradas y el cartel, todo escapado', function () {
        $stops = lpStops(7);
        $line = lpLine('Ñandú <b>&"\'', $stops);
        // Cartel de 5 paradas en la ida.
        $route = $line->route;
        $route->stops()->updateExistingPivot($stops[2]->id, ['on_sign' => false]);
        $route->stops()->updateExistingPivot($stops[3]->id, ['on_sign' => false]);

        $admin = lpUser('admin');
        $html = view('pdf.line', LineReportController::data($line, $admin))->render();

        expect($html)->toContain('Reporte de línea Ñandú &lt;b&gt;&amp;&quot;&#039;')
            ->not->toContain('<b>&"')
            ->toContain('Activa')
            ->toContain('Parada 1')->toContain('Parada 7')
            ->toContain('Esquema del recorrido (sin fondo de mapa)')
            ->toContain('data:image/svg+xml;base64,')
            ->toContain($admin->name);
        expect(substr_count($html, 'class="tag org"'))->toBeGreaterThanOrEqual(2);   // Origen en cartel (ida y vuelta)
    });

    it('funciona con una línea sin trazo ni paradas', function () {
        $line = lpLine('Vacía');

        $html = view('pdf.line', LineReportController::data($line, lpUser('admin')))->render();
        expect($html)->toContain('Sin cartel definido')->toContain('Sin trazo ni paradas para dibujar el esquema.')
            ->toContain('Sin paradas registradas.');

        $this->actingAs(lpUser('admin'))->get("/lines/{$line->id}/report")->assertOk();
    });

    it('funciona con una línea sin pareja', function () {
        $solo = Line::create(['name' => 'Solo', 'direction' => 'ida', 'color' => '000', 'active' => true]);

        $html = view('pdf.line', LineReportController::data($solo, lpUser('admin')))->render();
        expect($html)->toContain('todavía no tiene el sentido de vuelta');
        $this->actingAs(lpUser('admin'))->get("/lines/{$solo->id}/report")->assertOk();
    });
});

// ---------------------------------------------------------------------------
describe('RouteDiagram', function () {
    it('genera un SVG válido con la proporción correcta', function () {
        $path = [['lat' => -19.5, 'lng' => -65.7], ['lat' => -19.6, 'lng' => -65.8]];   // 0,1° x 0,1°
        $svg = RouteDiagram::svg($path, [['latitude' => -19.5, 'longitude' => -65.7, 'order' => 1, 'type' => 'origen']], '112233');

        $xml = simplexml_load_string($svg);
        expect($xml)->not->toBeFalse()->and((string) $xml->polyline['stroke'])->toBe('#112233');

        $pts = collect(explode(' ', (string) $xml->polyline['points']))->map(fn ($p) => array_map('floatval', explode(',', $p)));
        $w = abs($pts[1][0] - $pts[0][0]);
        $h = abs($pts[1][1] - $pts[0][1]);

        // ancho/alto = cos(latitud media), no 1.
        expect($w / $h)->toEqualWithDelta(cos(deg2rad(-19.55)), 0.02);
    });

    it('colorea origen en verde y destino en rojo', function () {
        $svg = RouteDiagram::svg([], [
            ['latitude' => -19.5, 'longitude' => -65.7, 'order' => 1, 'type' => 'origen'],
            ['latitude' => -19.6, 'longitude' => -65.8, 'order' => 2, 'type' => 'destino'],
        ]);

        expect($svg)->toContain('#16a34a')->toContain('#dc2626');
    });

    it('simplifica los trazos largos', function () {
        $path = collect(range(0, 999))->map(fn ($i) => ['lat' => -19.5 - $i / 10000, 'lng' => -65.7 - 0.01 * sin($i / 40)])->all();

        $xml = simplexml_load_string(RouteDiagram::svg($path, []));
        $count = count(explode(' ', (string) $xml->polyline['points']));

        expect($count)->toBeLessThanOrEqual(RouteDiagram::MAX_POINTS)->and($count)->toBeGreaterThan(2);
    });

    it('no falla con 0 o 1 punto', function () {
        expect(RouteDiagram::svg([], []))->toBeNull()
            ->and(RouteDiagram::dataUri([], []))->toBeNull();

        $one = RouteDiagram::svg([['lat' => -19.5, 'lng' => -65.7]], []);
        expect(simplexml_load_string($one))->not->toBeFalse();   // un punto: recuadro vacío, sin fallar

        $withStop = RouteDiagram::svg([['lat' => -19.5, 'lng' => -65.7]], [['latitude' => -19.5, 'longitude' => -65.7, 'order' => 1]]);
        expect(simplexml_load_string($withStop))->not->toBeFalse();
    });

    it('ignora un color no válido', function () {
        $svg = RouteDiagram::svg([['lat' => -19.5, 'lng' => -65.7], ['lat' => -19.6, 'lng' => -65.8]], [], '"><script>');

        expect($svg)->not->toContain('<script>')->toContain('#0ea5e9');
    });
});

// ---------------------------------------------------------------------------
describe('listado: búsqueda, filtros y paginación', function () {
    it('25 líneas dan 12, 12 y 1 por página', function () {
        foreach (range(1, 25) as $i) {
            lpLine(sprintf('L%02d', $i));
        }
        $admin = lpUser('admin');

        $p = fn ($n) => lpProps($this->actingAs($admin)->get("/lines?page=$n"))['lines'];

        expect($p(1)['data'])->toHaveCount(12)->and($p(2)['data'])->toHaveCount(12)->and($p(3)['data'])->toHaveCount(1)
            ->and($p(1)['total'])->toBe(25)
            ->and($p(1)['data'][0]['name'])->toBe('L01');

        $this->actingAs($admin)->get('/lines?page=99')->assertRedirect(route('lines.index', ['page' => 3]));
    });

    it('q encuentra por nombre de línea y por nombre de parada (sin tildes ni mayúsculas)', function () {
        $s = Stop::create(['name' => 'Plaza América', 'latitude' => -19.5, 'longitude' => -65.7]);
        $t = Stop::create(['name' => 'Terminal', 'latitude' => -19.6, 'longitude' => -65.8]);
        lpLine('Norte', [$s, $t]);
        lpLine('Sur', [$t, Stop::create(['name' => 'Mercado', 'latitude' => -19.7, 'longitude' => -65.9])]);
        $admin = lpUser('admin');

        $names = fn ($q) => collect(lpProps($this->actingAs($admin)->get('/lines?q='.urlencode($q)))['lines']['data'])->pluck('name')->all();

        expect($names('nor'))->toBe(['Norte'])
            ->and($names('AMERICA'))->toBe(['Norte'])      // parada, sin tildes
            ->and($names('terminal'))->toBe(['Norte', 'Sur'])
            ->and($names('zzz'))->toBe([]);
    });

    it('filtra por estado, parada, asignados y orden, y se combinan', function () {
        $s1 = Stop::create(['name' => 'P1', 'latitude' => -19.5, 'longitude' => -65.7]);
        $s2 = Stop::create(['name' => 'P2', 'latitude' => -19.6, 'longitude' => -65.8]);
        $a = lpLine('A', [$s1, $s2]);
        $b = lpLine('B', [$s2, Stop::create(['name' => 'P3', 'latitude' => -19.7, 'longitude' => -65.9])], ['active' => false]);
        $c = lpLine('C', [$s1, $s2]);

        // A: 2 asignados hoy (uno por la fila de vuelta, que cuenta para la misma línea); C: 1; B: ninguno.
        foreach ([[$a, 1], [$a->pair, 1], [$c, 1]] as [$row, $n]) {
            Assignment::create(['line_id' => $row->id, 'member_id' => makeEligibleMember()->id, 'date' => today()->toDateString(), 'status' => 'aprobado']);
        }
        $admin = lpUser('admin');
        $get = fn (array $q) => collect(lpProps($this->actingAs($admin)->get('/lines?'.http_build_query($q)))['lines']['data']);

        expect($get(['status' => 'activa'])->pluck('name')->all())->toBe(['A', 'C'])
            ->and($get(['status' => 'inactiva'])->pluck('name')->all())->toBe(['B'])
            ->and($get(['stop' => $s1->id])->pluck('name')->all())->toBe(['A', 'C'])
            ->and($get(['stop' => $s2->id])->pluck('name')->all())->toBe(['A', 'B', 'C'])
            ->and($get(['assigned' => 'con'])->pluck('name')->all())->toBe(['A', 'C'])
            ->and($get(['assigned' => 'sin'])->pluck('name')->all())->toBe(['B'])
            ->and($get(['sort' => 'name_desc'])->pluck('name')->all())->toBe(['C', 'B', 'A'])
            ->and($get(['sort' => 'assigned_desc'])->pluck('name')->first())->toBe('A')
            ->and($get(['sort' => 'assigned_desc'])->first()['assigned'])->toBe(2)
            ->and($get(['stop' => $s2->id, 'status' => 'activa', 'assigned' => 'con', 'sort' => 'name_desc'])->pluck('name')->all())->toBe(['C', 'A']);
    });

    it('la paginación conserva los filtros y valida los parámetros', function () {
        foreach (range(1, 14) as $i) {
            lpLine(sprintf('L%02d', $i));
        }
        $admin = lpUser('admin');

        $lines = lpProps($this->actingAs($admin)->get('/lines?status=activa&sort=name_desc'))['lines'];
        expect($lines['next_page_url'])->toContain('status=activa')->toContain('sort=name_desc');

        $this->actingAs($admin)->get('/lines?status=otra')->assertSessionHasErrors('status');
        $this->actingAs($admin)->get('/lines?sort=x')->assertSessionHasErrors('sort');
        $this->actingAs($admin)->get('/lines?stop=abc')->assertSessionHasErrors('stop');
    });

    it('el número de consultas es el mismo con 12 que con 60 líneas', function () {
        $stops = lpStops(3);
        $admin = lpUser('admin');
        $count = function () use ($admin) {
            $this->actingAs($admin)->get('/lines?q=par&status=activa&assigned=sin&sort=assigned_desc')->assertOk();   // calienta
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($admin)->get('/lines?q=par&status=activa&assigned=sin&sort=assigned_desc')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        foreach (range(1, 12) as $i) {
            lpLine("A$i", $stops);
        }
        $few = $count();

        foreach (range(13, 60) as $i) {
            lpLine("A$i", $stops);
        }
        $many = $count();

        expect($many)->toBe($few);
    });
});

// ---------------------------------------------------------------------------
describe('permisos', function () {
    it('lines.view para el listado; create, edit y delete protegen sus rutas', function () {
        $stops = lpStops(2);
        $line = lpLine('A', $stops);
        $payload = lpPayload($stops, ['name' => 'Nueva2']);

        foreach (['admin' => [true, true, true, true], 'secretary' => [true, false, false, false], 'manager' => [true, false, false, false], 'member' => [false, false, false, false]] as $role => [$view, $create, $edit, $delete]) {
            $user = lpUser($role);
            $ok = fn ($response, bool $allowed) => $allowed ? expect($response->status())->not->toBe(403) : $response->assertForbidden();

            $this->actingAs($user)->get('/lines')->{$view ? 'assertOk' : 'assertForbidden'}();
            $ok($this->actingAs($user)->post('/lines', $payload), $create);
            $ok($this->actingAs($user)->put("/lines/{$line->id}", ['name' => 'A']), $edit);
            $ok($this->actingAs($user)->delete("/lines/{$line->id}"), $delete);
        }
    });
});
