<?php

use App\Models\Assignment;
use App\Models\Charge;
use App\Models\Line;
use App\Support\LinePairing;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Helpers/reports.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'America/La_Paz'));
});

afterEach(fn () => Carbon::setTestNow());

function rfProps($test, string $url): array
{
    $props = [];
    $test->actingAs(rpUser('manager'))->get($url)->assertOk()
        ->assertInertia(function (Assert $page) use (&$props) {
            $page->component('Reports/Index');
            $props = $page->toArray()['props'];
        });

    return $props;
}

/** Filas de datos del Excel: sin el encabezado ni las filas de totales. */
function rfExcelRows($test, string $url, int $totalRows): int
{
    $response = $test->actingAs(rpUser('manager'))->get($url)->assertOk();
    $file = $response->baseResponse->getFile();
    $path = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
    copy($file->getPathname(), $path);

    return \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->getHighestRow() - 1 - $totalRows;
}

/** Líneas A (ida y vuelta) y B, con asignaciones en septiembre, octubre y noviembre de 2026. */
function rfAssignments(): array
{
    $d = rpDataset();
    $ida = Line::create(['name' => 'A', 'direction' => 'ida', 'color' => '0ea5e9', 'active' => true]);
    $vuelta = Line::create(['name' => 'A', 'direction' => 'vuelta', 'color' => '0ea5e9', 'active' => true]);
    $b = Line::create(['name' => 'B', 'direction' => 'ida', 'color' => 'f43f5e', 'active' => true]);
    LinePairing::link($ida, $vuelta);

    foreach ([
        [$ida, 'm1', '2026-09-30'], [$ida, 'm1', '2026-10-01'], [$vuelta, 'm2', '2026-10-15'], [$b, 'm1', '2026-10-15'],
        [$b, 'm1', '2026-10-16'], [$ida, 'm1', '2026-11-01'], [$b, 'm2', '2026-11-25'],
    ] as [$line, $member, $date]) {
        Assignment::create(['line_id' => $line->id, 'member_id' => $d[$member]->id, 'date' => $date, 'status' => 'aprobado']);
    }

    return $d + ['lineA' => $ida];
}

describe('pagos', function () {
    it('cada filtro, solo y combinado, devuelve exactamente las filas y los totales esperados', function (string $query, array $expected, array $totals) {
        $d = rpDataset();
        $query = str_replace(['{a}', '{b}'], [$d['a']->id, $d['b']->id], $query);

        $payments = rfProps($this, '/reports?tab=payments&'.$query)['payments'];
        $ids = collect($payments['rows']['data'])->pluck('id')->sort()->values()->all();

        expect($ids)->toBe(array_map(fn ($k) => $d[$k]->id, $expected))
            ->and([(float) $payments['totals']['charged'], (float) $payments['totals']['paid'], (float) $payments['totals']['balance']])->toEqual($totals)
            ->and($payments['by_method']['efectivo']['total'] + $payments['by_method']['transferencia']['total'])->toEqual($totals[1]);
    })->with([
        'cobro' => ['charge_id={a}', ['p1', 'p2'], [200, 200, 0]],
        'desde' => ['date_from=2026-03-15', ['p3', 'p4', 'p5'], [150, 70, 80]],
        'hasta' => ['date_to=2026-03-12', ['p1', 'p2'], [200, 200, 0]],
        'método efectivo' => ['method=efectivo', ['p1', 'p4', 'p5'], [200, 170, 30]],
        'método transferencia' => ['method=transferencia', ['p2'], [100, 100, 0]],
        'pendiente' => ['status=pendiente', ['p3', 'p5'], [100, 20, 80]],
        'realizado' => ['status=realizado', ['p1', 'p2', 'p4'], [250, 250, 0]],
        'rango y método' => ['date_from=2026-03-01&date_to=2026-03-31&method=efectivo', ['p1'], [100, 100, 0]],
        'cobro, estado y rango' => ['charge_id={b}&status=realizado&date_from=2026-04-01&date_to=2026-04-30', ['p4'], [50, 50, 0]],
    ]);

    it('los totales son de todo lo filtrado y la página 2 conserva los filtros', function () {
        $d = rpDataset();
        $c = Charge::create(['name' => 'Cuota C', 'description' => null, 'amount' => 10]);
        foreach (range(1, 25) as $i) {
            rpPayment($d['m1'], $c, '2026-05-01', 'pendiente');
        }
        $query = "tab=payments&charge_id={$c->id}&date_from=2026-05-01&date_to=2026-05-31&status=pendiente";

        $payments = rfProps($this, '/reports?'.$query)['payments'];
        $next = $payments['rows']['next_page_url'];
        parse_str(parse_url($next, PHP_URL_QUERY), $params);

        expect($payments['rows']['data'])->toHaveCount(20)
            ->and((float) $payments['totals']['charged'])->toBe(250.0)
            ->and($params)->toEqual(['tab' => 'payments', 'charge_id' => (string) $c->id, 'date_from' => '2026-05-01', 'date_to' => '2026-05-31', 'status' => 'pendiente', 'page' => '2'])
            ->and(rfProps($this, $next)['payments']['rows']['data'])->toHaveCount(5);
    });

    it('con estado pendiente se ignora el método: en filas, filtros, paginación y Excel', function () {
        $d = rpDataset();

        $props = rfProps($this, '/reports?tab=payments&status=pendiente&method=efectivo');

        expect($props['filters'])->toEqual(['tab' => 'payments', 'status' => 'pendiente'])
            ->and($props['payments']['totals']['count'])->toBe(2)
            ->and($props['payments']['rows']['first_page_url'])->not->toContain('method')
            ->and(rfExcelRows($this, '/reports/payments/export?status=pendiente&method=transferencia', 3))->toBe(2);
    });

    it('no arrastra filtros de otra pestaña', function () {
        rpDataset();

        expect(rfProps($this, '/reports?tab=payments&member_status=todos&line=1')['filters'])->toBe(['tab' => 'payments']);
    });
});

describe('afiliados', function () {
    it('devuelve el estado efectivo, activo por defecto', function (string $query, string $status, int $total) {
        rpDataset();

        $props = rfProps($this, '/reports?tab=members'.$query);

        expect($props['filters']['member_status'])->toBe($status)->and($props['members']['totals']['members'])->toBe($total);
    })->with([
        ['', 'activo', 2], ['&member_status=activo', 'activo', 2], ['&member_status=inactivo', 'inactivo', 1],
        ['&member_status=suspendido', 'suspendido', 1], ['&member_status=todos', 'todos', 4],
    ]);

    it('la página 2 conserva el estado', function () {
        rpDataset();
        foreach (range(10, 34) as $i) {
            rpMember("20000$i", "N$i", "Ap$i", 'X');
        }

        expect(rfProps($this, '/reports?tab=members&member_status=todos')['members']['rows']['next_page_url'])
            ->toContain('member_status=todos')->toContain('tab=members');
    });
});

describe('asignaciones: rango efectivo', function () {
    it('nunca queda invertido y los filtros llegan resueltos', function (string $query, string $from, string $to, int $total) {
        rfAssignments();

        $props = rfProps($this, '/reports?tab=assignments'.$query);
        $a = $props['assignments'];

        expect($props['filters'])->toMatchArray(['date_from' => $from, 'date_to' => $to])
            ->and([$a['from'], $a['to']])->toBe([$from, $to])
            ->and($a['totals']['assignments'])->toBe($total)
            ->and($a['rows']['total'])->toBe($total)
            ->and(array_sum(array_column($a['by_line'], 'total')))->toBe($total)
            ->and(array_sum(array_column($a['by_day'], 'total')))->toBe($total)
            // La exportación usa el mismo rango resuelto.
            ->and(rfExcelRows($this, '/reports/assignments/export?'.ltrim($query, '&'), 1))->toBe($total);
    })->with([
        'sin fechas' => ['', '2026-11-01', '2026-11-25', 2],
        'solo hasta, anterior al mes actual' => ['&date_to=2026-10-15', '2026-10-01', '2026-10-15', 3],
        'solo desde' => ['&date_from=2026-10-16', '2026-10-16', '2026-11-25', 3],
        'solo desde futuro' => ['&date_from=2027-01-01', '2027-01-01', '2027-01-01', 0],
        'ambas' => ['&date_from=2026-09-30&date_to=2026-10-01', '2026-09-30', '2026-10-01', 2],
    ]);

    it('el filtro por línea cuenta la línea completa (ida y vuelta)', function () {
        $d = rfAssignments();
        $query = "date_from=2026-10-01&date_to=2026-11-25&line={$d['lineA']->id}";

        $a = rfProps($this, '/reports?tab=assignments&'.$query)['assignments'];

        expect($a['totals']['assignments'])->toBe(3)
            ->and($a['by_line'])->toHaveCount(1)
            ->and(rfExcelRows($this, '/reports/assignments/export?'.$query, 1))->toBe(3);
    });

    it('la página 2 conserva rango y línea', function () {
        $d = rfAssignments();
        foreach (range(2, 22) as $day) {
            Assignment::create(['line_id' => $d['lineA']->id, 'member_id' => $d['m3']->id, 'date' => sprintf('2026-11-%02d', $day), 'status' => 'aprobado']);
        }

        $url = rfProps($this, "/reports?tab=assignments&line={$d['lineA']->id}")['assignments']['rows']['next_page_url'];

        expect($url)->toContain('date_from=2026-11-01')->toContain('date_to=2026-11-25')->toContain('line='.$d['lineA']->id);
    });
});

it('la cantidad de filas del Excel coincide con el total en pantalla', function (string $tab, string $query, int $totalRows) {
    rfAssignments();

    $report = rfProps($this, "/reports?tab=$tab&$query")[$tab];

    expect(rfExcelRows($this, "/reports/$tab/export?$query", $totalRows))->toBe($report['rows']['total']);
})->with([
    ['payments', '', 3], ['payments', 'method=efectivo', 3], ['members', 'member_status=todos', 1], ['members', '', 1],
    ['assignments', 'date_to=2026-10-15', 1],
]);

it('los filtros inválidos responden con errores de validación, nunca 500', function (string $query, string $field) {
    rpDataset();
    $manager = rpUser('manager');

    foreach (['/reports?', '/reports/payments/export?', '/reports/members/export?', '/reports/assignments/export?'] as $path) {
        $this->actingAs($manager)->from('/reports')->get($path.$query)->assertRedirect('/reports')->assertSessionHasErrors($field);
    }
})->with([
    ['date_from=2026-03-05&date_to=2026-03-01', 'date_to'], ['charge_id=9999', 'charge_id'], ['method=cheque', 'method'],
    ['status=parcial', 'status'], ['member_status=raro', 'member_status'], ['tab=otro', 'tab'], ['line=abc', 'line'],
    ['status[]=x', 'status'], ['method[]=x', 'method'], ['member_status[]=x', 'member_status'], ['tab[]=x', 'tab'],
    ['charge_id[]=1', 'charge_id'], ['line[]=1', 'line'], ['date_from[]=x', 'date_from'], ['date_to[]=x', 'date_to'],
    ['date_from[]=x&date_to=2026-03-01', 'date_from'],
]);

it('"Pendiente" en el informe coincide con la morosidad del dashboard', function () {
    rpDataset();
    $manager = rpUser('manager');

    $delinquency = $this->actingAs($manager)->get('/dashboard')->viewData('page')['props']['blocks']['delinquency'];
    $payments = rfProps($this, '/reports?tab=payments&status=pendiente')['payments'];

    expect((float) $payments['totals']['balance'])->toBe((float) $delinquency['balance'])
        ->and(collect($payments['rows']['data'])->pluck('ci')->unique()->count())->toBe($delinquency['members']);
});
