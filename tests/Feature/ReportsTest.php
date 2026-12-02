<?php

use App\Models\Assignment;
use App\Models\Charge;
use App\Models\License;
use App\Models\Line;
use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Person;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

require_once __DIR__.'/../Helpers/reports.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

afterEach(function () {
    gc_collect_cycles();   // libera las hojas de cálculo leídas en la prueba
});

function rpProps($response): array
{
    return $response->viewData('page')['props'];
}

function rpSheet($response): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
{
    $file = $response->baseResponse->getFile();
    $path = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
    copy($file->getPathname(), $path);

    return IOFactory::load($path)->getActiveSheet();
}

// ---------------------------------------------------------------------------
// Informe de pagos
// ---------------------------------------------------------------------------

describe('informe de pagos', function () {
    it('los totales coinciden con una suma directa sobre los datos', function () {
        rpDataset();

        $payments = rpProps($this->actingAs(rpUser('manager'))->get('/reports?tab=payments'))['payments'];

        expect($payments['totals'])->toBe(['count' => 5, 'charged' => 350.0, 'paid' => 270.0, 'balance' => 80.0])
            ->and($payments['totals']['charged'])->toBe((float) Payment::sum('amount'))
            ->and($payments['totals']['paid'])->toBe((float) PaymentTransaction::sum('amount'))
            ->and($payments['by_method'])->toBe([
                'efectivo' => ['count' => 3, 'total' => 170.0],
                'transferencia' => ['count' => 1, 'total' => 100.0],
            ]);
    });

    it('cada fila muestra monto, pagado, saldo, estado y método con la misma lógica del estado de cuenta', function () {
        $d = rpDataset();

        $rows = collect(rpProps($this->actingAs(rpUser('manager'))->get('/reports?tab=payments'))['payments']['rows']['data'])->keyBy('id');

        expect($rows[$d['p1']->id])->toMatchArray(['member' => 'Peña Lara Ñandú', 'ci' => '1000001', 'charge' => 'Cuota A', 'amount' => 100.0, 'paid' => 100.0, 'balance' => 0.0, 'status' => 'realizado', 'method' => 'efectivo', 'date' => '2026-03-10'])
            ->and($rows[$d['p3']->id])->toMatchArray(['amount' => 50.0, 'paid' => 0.0, 'balance' => 50.0, 'status' => 'pendiente', 'method' => null])
            ->and($rows[$d['p5']->id])->toMatchArray(['amount' => 50.0, 'paid' => 20.0, 'balance' => 30.0])
            ->and($rows[$d['p2']->id]['method'])->toBe('transferencia');

        // El estado de cuenta del afiliado usa exactamente los mismos números.
        $statement = \App\Support\AccountStatement::for($d['m2']);
        expect($statement['totals'])->toBe(['charged' => 150.0, 'paid' => 120.0, 'balance' => 30.0]);
    });

    it('filtra por cobro, rango de fechas, método y estado', function () {
        $d = rpDataset();
        $manager = rpUser('manager');
        $totals = fn (string $q) => rpProps($this->actingAs($manager)->get('/reports?tab=payments&'.$q))['payments']['totals'];

        expect($totals('charge_id='.$d['a']->id))->toBe(['count' => 2, 'charged' => 200.0, 'paid' => 200.0, 'balance' => 0.0])
            ->and($totals('charge_id='.$d['b']->id))->toBe(['count' => 3, 'charged' => 150.0, 'paid' => 70.0, 'balance' => 80.0])
            ->and($totals('date_from=2026-03-01&date_to=2026-03-31'))->toBe(['count' => 3, 'charged' => 250.0, 'paid' => 200.0, 'balance' => 50.0])
            ->and($totals('date_from=2026-04-01'))->toBe(['count' => 2, 'charged' => 100.0, 'paid' => 70.0, 'balance' => 30.0])
            ->and($totals('date_to=2026-03-10'))->toBe(['count' => 1, 'charged' => 100.0, 'paid' => 100.0, 'balance' => 0.0])
            ->and($totals('status=pendiente'))->toBe(['count' => 2, 'charged' => 100.0, 'paid' => 20.0, 'balance' => 80.0])
            ->and($totals('status=realizado'))->toBe(['count' => 3, 'charged' => 250.0, 'paid' => 250.0, 'balance' => 0.0])
            ->and($totals('method=transferencia'))->toBe(['count' => 1, 'charged' => 100.0, 'paid' => 100.0, 'balance' => 0.0])
            ->and($totals('method=efectivo'))->toBe(['count' => 3, 'charged' => 200.0, 'paid' => 170.0, 'balance' => 30.0])
            ->and($totals('charge_id='.$d['b']->id.'&status=pendiente&date_from=2026-04-01'))->toBe(['count' => 1, 'charged' => 50.0, 'paid' => 20.0, 'balance' => 30.0]);

        // El subtotal por método respeta los mismos filtros.
        $byMethod = rpProps($this->actingAs($manager)->get('/reports?tab=payments&charge_id='.$d['a']->id))['payments']['by_method'];
        expect($byMethod)->toBe(['efectivo' => ['count' => 1, 'total' => 100.0], 'transferencia' => ['count' => 1, 'total' => 100.0]]);

        // Las filas devueltas son las del filtro.
        $ids = collect(rpProps($this->actingAs($manager)->get('/reports?tab=payments&status=pendiente'))['payments']['rows']['data'])->pluck('id')->sort()->values()->all();
        expect($ids)->toBe([$d['p3']->id, $d['p5']->id]);
    });

    it('los totales no dependen de la página visible', function () {
        $d = rpDataset();
        $c = Charge::create(['name' => 'Cuota C', 'description' => null, 'amount' => 10]);
        foreach (range(1, 25) as $i) {
            rpPayment($d['m1'], $c, '2026-05-01', 'pendiente');
        }
        $manager = rpUser('manager');

        $page1 = rpProps($this->actingAs($manager)->get('/reports?tab=payments'))['payments'];
        $page2 = rpProps($this->actingAs($manager)->get('/reports?tab=payments&page=2'))['payments'];

        expect($page1['rows']['data'])->toHaveCount(20)
            ->and($page2['rows']['data'])->toHaveCount(10)
            ->and($page1['rows']['total'])->toBe(30)
            ->and($page1['totals'])->toBe(['count' => 30, 'charged' => 600.0, 'paid' => 270.0, 'balance' => 330.0])
            ->and($page2['totals'])->toBe($page1['totals'])
            ->and($page2['by_method'])->toBe($page1['by_method']);
    });

    it('valida los filtros', function () {
        $manager = rpUser('manager');

        $this->actingAs($manager)->get('/reports?tab=payments&method=cheque')->assertSessionHasErrors(['method' => 'El método debe ser efectivo o transferencia.']);
        $this->actingAs($manager)->get('/reports?tab=payments&status=parcial')->assertSessionHasErrors('status');
        $this->actingAs($manager)->get('/reports?tab=payments&charge_id=9999')->assertSessionHasErrors('charge_id');
        $this->actingAs($manager)->get('/reports?tab=payments&date_from=ayer')->assertSessionHasErrors('date_from');
        $this->actingAs($manager)->get('/reports?tab=payments&date_from=2026-03-05&date_to=2026-03-01')->assertSessionHasErrors('date_to');
        $this->actingAs($manager)->get('/reports?tab=otro')->assertSessionHasErrors('tab');
    });

    it('el listado no genera consultas N+1', function () {
        $d = rpDataset();
        $manager = rpUser('manager');

        $queries = function () use ($manager) {
            $this->actingAs($manager)->get('/reports?tab=payments')->assertOk();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($manager)->get('/reports?tab=payments')->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $few = $queries();
        $c = Charge::create(['name' => 'Cuota C', 'description' => null, 'amount' => 10]);
        foreach (range(1, 15) as $i) {
            rpPayment($d['m2'], $c, '2026-05-01', 'realizado', 'efectivo');
        }

        expect($queries())->toBe($few);
    });
});

// ---------------------------------------------------------------------------
// Informe de afiliados
// ---------------------------------------------------------------------------

describe('informe de afiliados', function () {
    it('por defecto lista solo los activos, con totales de la base de datos', function () {
        rpDataset();

        $members = rpProps($this->actingAs(rpUser('manager'))->get('/reports?tab=members'))['members'];

        expect($members['status'])->toBe('activo')
            ->and($members['totals'])->toBe(['members' => 2, 'vehicles' => 3])
            ->and($members['rows']['data'])->toHaveCount(2)
            ->and($members['rows']['data'][0])->toMatchArray([
                'ci' => '1000001', 'member' => 'Peña Lara Ñandú', 'phone' => '70000000', 'status' => 'activo',
                'affiliation_date' => '2020-02-15', 'license' => 'L1000001', 'license_expiration' => '2030-06-30', 'vehicles' => 2,
            ])
            ->and($members['rows']['data'][1]['vehicles'])->toBe(1);
    });

    it('el filtro de estado incluye y excluye lo correcto', function () {
        rpDataset();
        $manager = rpUser('manager');
        $get = fn (string $status) => rpProps($this->actingAs($manager)->get('/reports?tab=members&member_status='.$status))['members'];

        expect($get('inactivo')['totals'])->toBe(['members' => 1, 'vehicles' => 0])
            ->and($get('suspendido')['totals']['members'])->toBe(1)
            ->and($get('todos')['totals'])->toBe(['members' => 4, 'vehicles' => 3])
            ->and(collect($get('todos')['rows']['data'])->pluck('ci')->sort()->values()->all())->toBe(['1000001', '1000002', '1000003', '1000004']);

        $this->actingAs($manager)->get('/reports?tab=members&member_status=raro')->assertSessionHasErrors('member_status');
    });

    it('los totales no dependen de la página', function () {
        rpDataset();
        foreach (range(10, 34) as $i) {
            rpMember("20000$i", "N$i", "Ap$i", 'X', 'activo', 1);
        }
        $manager = rpUser('manager');

        $p1 = rpProps($this->actingAs($manager)->get('/reports?tab=members'))['members'];
        $p2 = rpProps($this->actingAs($manager)->get('/reports?tab=members&page=2'))['members'];

        expect($p1['rows']['data'])->toHaveCount(20)->and($p2['rows']['data'])->toHaveCount(7)
            ->and($p1['totals'])->toBe(['members' => 27, 'vehicles' => 28])
            ->and($p2['totals'])->toBe($p1['totals']);
    });
});

// ---------------------------------------------------------------------------
// Informe de asignaciones
// ---------------------------------------------------------------------------

describe('informe de asignaciones', function () {
    function rpAssignments(): array
    {
        $d = rpDataset();
        $lineA = Line::create(['name' => 'A', 'direction' => 'ida', 'color' => '0ea5e9', 'active' => true]);
        $lineAv = Line::create(['name' => 'A', 'direction' => 'vuelta', 'color' => '0ea5e9', 'active' => true]);
        $lineB = Line::create(['name' => 'B', 'direction' => 'ida', 'color' => 'f43f5e', 'active' => true]);
        $lineBv = Line::create(['name' => 'B', 'direction' => 'vuelta', 'color' => 'f43f5e', 'active' => true]);
        \App\Support\LinePairing::link($lineA, $lineAv);
        \App\Support\LinePairing::link($lineB, $lineBv);

        $add = fn ($line, $member, $date, $status = 'aprobado') => Assignment::create([
            'line_id' => $line->id, 'member_id' => $member->id, 'date' => $date, 'status' => $status,
        ]);

        $add($lineA, $d['m1'], '2026-03-10');
        $add($lineB, $d['m2'], '2026-03-10');
        $add($lineBv, $d['m1'], '2026-03-11');   // historial en una fila "vuelta": cuenta como la línea B completa
        $add($lineA, $d['m2'], '2026-03-11');
        $add($lineA, $d['m1'], '2026-03-12', 'cancelado');   // no cuenta
        $add($lineA, $d['m2'], '2026-04-20');                // fuera del rango de marzo

        return $d;
    }

    it('cuenta por línea y por día solo las aprobadas, una línea completa por asignación', function () {
        rpAssignments();

        $a = rpProps($this->actingAs(rpUser('manager'))->get('/reports?tab=assignments&date_from=2026-03-01&date_to=2026-03-31'))['assignments'];

        expect($a['by_line'])->toBe([
            ['id' => Line::where('name', 'A')->where('direction', 'ida')->value('id'), 'label' => 'A', 'color' => '0ea5e9', 'total' => 2],
            ['id' => Line::where('name', 'B')->where('direction', 'ida')->value('id'), 'label' => 'B', 'color' => 'f43f5e', 'total' => 2],
        ])
            ->and($a['by_day'])->toBe([['date' => '2026-03-10', 'total' => 2], ['date' => '2026-03-11', 'total' => 2]])
            ->and($a['totals'])->toBe(['assignments' => 4, 'members' => 2, 'days' => 2])
            ->and($a['rows']['total'])->toBe(4)
            ->and($a['rows']['data'][0]['date'])->toBe('2026-03-11')   // más reciente primero
            ->and(collect($a['rows']['data'])->pluck('line')->unique()->sort()->values()->all())->toBe(['A', 'B']);
    });

    it('el rango y la línea incluyen y excluyen lo correcto', function () {
        rpAssignments();
        $manager = rpUser('manager');
        $totals = fn (string $q) => rpProps($this->actingAs($manager)->get('/reports?tab=assignments&'.$q))['assignments']['totals']['assignments'];

        expect($totals('date_from=2026-03-10&date_to=2026-03-10'))->toBe(2)
            ->and($totals('date_from=2026-03-01&date_to=2026-04-30'))->toBe(5)
            ->and($totals('date_from=2026-03-01&date_to=2026-04-30&line='.Line::where('name', 'A')->where('direction', 'ida')->value('id')))->toBe(3)
            ->and($totals('date_from=2026-03-01&date_to=2026-04-30&line='.Line::where('name', 'B')->where('direction', 'ida')->value('id')))->toBe(2)
            ->and($totals('date_from=2026-01-01&date_to=2026-02-28'))->toBe(0);
    });
});

// ---------------------------------------------------------------------------
// Exportación a Excel
// ---------------------------------------------------------------------------

describe('exportación a Excel', function () {
    it('el Excel de pagos se abre, con encabezados, montos numéricos, fechas, tildes y fila de totales', function () {
        rpDataset();

        $response = $this->actingAs(rpUser('manager'))->get('/reports/payments/export')->assertOk();
        expect($response->headers->get('Content-Disposition'))->toContain('informe-pagos-'.today()->toDateString().'.xlsx')
            ->and($response->headers->get('Content-Type'))->toContain('spreadsheetml');

        $sheet = rpSheet($response);

        expect(array_map(fn ($c) => $sheet->getCell($c.'1')->getValue(), range('A', 'I')))->toBe([
            'CI', 'Afiliado', 'Cobro', 'Monto (Bs)', 'Pagado (Bs)', 'Saldo (Bs)', 'Estado', 'Método', 'Fecha',
        ]);

        // 5 pagos + encabezado + 3 filas de totales.
        expect($sheet->getHighestRow())->toBe(9);

        // Fila de "Ñandú Peña" (aparece primero por apellido): tildes y ñ intactas.
        $names = collect(range(2, 6))->map(fn ($r) => $sheet->getCell("B$r")->getValue())->all();
        expect($names)->toContain('Peña Lara Ñandú');

        $row = collect(range(2, 6))->first(fn ($r) => $sheet->getCell("B$r")->getValue() === 'Peña Lara Ñandú' && $sheet->getCell("C$r")->getValue() === 'Cuota A');
        $money = $sheet->getCell("D$row");
        expect($money->getValue())->toBeNumeric()->and((float) $money->getValue())->toBe(100.0)
            ->and($money->getDataType())->toBe('n')
            ->and($sheet->getStyle("D$row")->getNumberFormat()->getFormatCode())->toBe('#,##0.00')
            ->and((float) $sheet->getCell("E$row")->getValue())->toBe(100.0)
            ->and((float) $sheet->getCell("F$row")->getValue())->toBe(0.0);

        $date = $sheet->getCell("I$row");
        expect($date->getDataType())->toBe('n')
            ->and($sheet->getStyle("I$row")->getNumberFormat()->getFormatCode())->toBe('dd/mm/yyyy')
            ->and(Date::excelToDateTimeObject($date->getValue())->format('Y-m-d'))->toBe('2026-03-10');

        // Totales: TOTAL (cobrado, pagado, saldo) y subtotales por método.
        expect($sheet->getCell('B7')->getValue())->toBe('TOTAL')
            ->and((float) $sheet->getCell('D7')->getValue())->toBe(350.0)
            ->and((float) $sheet->getCell('E7')->getValue())->toBe(270.0)
            ->and((float) $sheet->getCell('F7')->getValue())->toBe(80.0)
            ->and($sheet->getCell('B8')->getValue())->toBe('Subtotal efectivo')->and((float) $sheet->getCell('E8')->getValue())->toBe(170.0)
            ->and($sheet->getCell('B9')->getValue())->toBe('Subtotal transferencia')->and((float) $sheet->getCell('E9')->getValue())->toBe(100.0);
    });

    it('respeta los mismos filtros', function () {
        $d = rpDataset();

        $sheet = rpSheet($this->actingAs(rpUser('manager'))->get('/reports/payments/export?status=pendiente&charge_id='.$d['b']->id));

        // 2 pagos + encabezado + 3 totales; saldo total 80.
        expect($sheet->getHighestRow())->toBe(6)
            ->and((float) $sheet->getCell('F4')->getValue())->toBe(80.0);
    });

    it('neutraliza las celdas de texto que empiezan con = + - @ (inyección de fórmulas)', function () {
        $d = rpDataset();
        $d['m2']->person->update(['name' => '=HYPERLINK("http://malo.example","clic")']);
        Charge::where('id', $d['b']->id)->update(['name' => '+cmd|calc']);
        Charge::where('id', $d['a']->id)->update(['name' => '@SUM(1+1)']);
        $d['m3']->person->update(['name' => '-2+3']);

        $sheet = rpSheet($this->actingAs(rpUser('manager'))->get('/reports/payments/export'));

        $texts = [];
        foreach (range(2, 6) as $r) {
            foreach (['B', 'C'] as $col) {
                $cell = $sheet->getCell("$col$r");
                $texts[] = (string) $cell->getValue();
                expect($cell->getDataType())->not->toBe('f');   // ninguna fórmula
            }
        }

        $risky = array_filter($texts, fn ($t) => str_contains($t, 'HYPERLINK') || str_contains($t, 'cmd|calc') || str_contains($t, '@SUM') || str_contains($t, '-2+3'));
        expect($risky)->not->toBeEmpty();
        foreach ($texts as $t) {
            expect($t)->not->toMatch('/^[=+\-@]/');   // todo texto de riesgo empieza con la comilla simple
        }
        expect($texts)->toContain("'+cmd|calc")->toContain("'@SUM(1+1)");
    });

    it('el Excel de afiliados trae encabezados, fechas, vehículos y total', function () {
        rpDataset();

        $sheet = rpSheet($this->actingAs(rpUser('manager'))->get('/reports/members/export'));

        expect(array_map(fn ($c) => $sheet->getCell($c.'1')->getValue(), range('A', 'H')))->toBe([
            'CI', 'Afiliado', 'Teléfono', 'Estado', 'Fecha de afiliación', 'Licencia', 'Vencimiento de licencia', 'Vehículos',
        ])
            ->and($sheet->getHighestRow())->toBe(4)   // 2 activos + encabezado + total
            ->and($sheet->getCell('B2')->getValue())->toBe('Peña Lara Ñandú')
            ->and($sheet->getCell('H2')->getValue())->toBe(2)
            ->and(Date::excelToDateTimeObject($sheet->getCell('E2')->getValue())->format('Y-m-d'))->toBe('2020-02-15')
            ->and($sheet->getCell('B4')->getValue())->toBe('TOTAL: 2 afiliados')
            ->and($sheet->getCell('H4')->getValue())->toBe(3);
    });

    it('el Excel de asignaciones respeta el rango y el estado aprobado', function () {
        rpAssignments();

        $sheet = rpSheet($this->actingAs(rpUser('manager'))->get('/reports/assignments/export?date_from=2026-03-01&date_to=2026-03-31'));

        expect(array_map(fn ($c) => $sheet->getCell($c.'1')->getValue(), range('A', 'D')))->toBe(['Fecha', 'CI', 'Afiliado', 'Línea'])
            ->and($sheet->getHighestRow())->toBe(6)   // 4 + encabezado + total
            ->and($sheet->getCell('C6')->getValue())->toBe('TOTAL: 4 asignaciones');
    });

    it('exporta volúmenes grandes por chunks sin perder filas', function () {
        $d = rpDataset();
        $c = Charge::create(['name' => 'Cuota C', 'description' => null, 'amount' => 10]);
        foreach (range(1, 1100) as $i) {
            Payment::create(['member_id' => $d['m1']->id, 'charge_id' => $c->id, 'amount' => 10, 'payment_method' => 'efectivo', 'date' => '2026-06-01', 'status' => 'pendiente']);
        }

        $sheet = rpSheet($this->actingAs(rpUser('manager'))->get('/reports/payments/export'));

        expect($sheet->getHighestRow())->toBe(1 + 1105 + 3)
            ->and((float) $sheet->getCell('D'.(1 + 1105 + 1))->getValue())->toBe(350.0 + 11000.0);
    });
});

// ---------------------------------------------------------------------------
// Permisos
// ---------------------------------------------------------------------------

describe('permisos de los informes', function () {
    $urls = [
        '/reports', '/reports?tab=members', '/reports?tab=assignments',
        '/reports/payments/export', '/reports/members/export', '/reports/assignments/export',
    ];

    it('el secretario y el afiliado reciben 403 en informes y exportaciones', function (string $role) use ($urls) {
        $user = rpUser($role);

        foreach ($urls as $url) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
    })->with(['secretary', 'member']);

    it('el gerente accede a informes y exportaciones', function (string $role) use ($urls) {
        $user = rpUser($role);

        foreach ($urls as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
    })->with(['manager']);

    it('el admin NO tiene reports.view: recibe 403 en informes y exportaciones', function () use ($urls) {
        $admin = rpUser('admin');

        foreach ($urls as $url) {
            $this->actingAs($admin)->get($url)->assertForbidden();
        }
    });

    it('un invitado es redirigido al login', function () use ($urls) {
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    });

    it('el enlace "Informes" del menú depende de reports.view', function (string $role, bool $sees) {
        $permissions = rpProps($this->actingAs(rpUser($role))->get('/dashboard'))['auth']['user']['permissions'];

        expect(in_array('reports.view', $permissions, true))->toBe($sees);
    })->with([['manager', true], ['admin', false], ['secretary', false], ['member', false]]);
});
