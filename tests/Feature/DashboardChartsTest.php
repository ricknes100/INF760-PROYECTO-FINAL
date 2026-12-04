<?php

use App\Models\Assignment;
use App\Models\Charge;
use App\Models\Line;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Support\LinePairing;
use App\Support\PaymentBalances;
use Database\Seeders\DemoDashboardSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

require_once __DIR__.'/../Helpers/reports.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Carbon::setTestNow(Carbon::parse('2026-04-10 10:00:00', 'America/La_Paz'));
});

afterEach(fn () => Carbon::setTestNow());

/** Carga las props diferidas como lo hace el navegador (recarga parcial). */
function dcProps($test, User $user, string $query = '', string $only = 'charts'): array
{
    $test->actingAs($user)->get('/dashboard')->assertOk();

    return $test->actingAs($user)->get('/dashboard?'.$query, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'Dashboard',
        'X-Inertia-Partial-Data' => $only,
    ])->assertOk()->json('props');
}

function dcCharts($test, User $user, string $query = ''): array
{
    return dcProps($test, $user, $query)['charts'];
}

it('la carga inicial no incluye charts (van diferidos) y sí los rangos', function () {
    $props = $this->actingAs(rpUser('admin'))->get('/dashboard')->viewData('page');

    expect($props['props'])->not->toHaveKey('charts')
        ->and($props['props']['ranges'])->toBe(['collection' => 6, 'days' => 14])
        ->and($props['deferredProps']['default'])->toBe(['charts']);
});

it('cada rol recibe exactamente las claves de charts que le permiten sus permisos', function (string $role, array $keys) {
    $data = rpDataset();
    $user = $role === 'member' ? tap($data['m1']->user)->assignRole('member') : rpUser($role);

    expect(array_keys(dcCharts($this, $user)))->toEqualCanonicalizing($keys);
})->with([
    'gerente' => ['manager', ['charge_progress', 'month_trend', 'collection_monthly']],
    'secretario' => ['secretary', ['payments_daily', 'charge_progress', 'assignments_by_line', 'assignments_trend']],
    'admin' => ['admin', ['members_by_status', 'payments_daily', 'charge_progress', 'assignments_by_line', 'assignments_trend', 'users_by_role']],
    'afiliado' => ['member', ['my_payments_monthly']],
]);

it('un afiliado solo suma sus propios pagos', function () {
    $d = rpDataset();
    $d['m1']->user->assignRole('member');
    $d['m2']->user->assignRole('member');

    $total = fn (User $u) => array_sum(array_column(dcCharts($this, $u)['my_payments_monthly'], 'total'));

    expect((float) $total($d['m1']->user))->toBe(100.0)     // p1
        ->and((float) $total($d['m2']->user))->toBe(120.0)  // p2 (100) + p5 (20)
        ->and(dcCharts($this, $d['m1']->user)['my_payments_monthly'])->toHaveCount(12);
});

it('la serie mensual coincide con la base y rellena con 0 los meses sin datos', function () {
    rpDataset();
    $manager = rpUser('manager');

    $months = dcCharts($this, $manager)['collection_monthly'];
    expect(array_column($months, 'month'))->toBe(['2025-11', '2025-12', '2026-01', '2026-02', '2026-03', '2026-04'])
        ->and($months[0]['efectivo'] + $months[0]['transferencia'])->toEqual(0)
        ->and($months[4])->toMatchArray(['from' => '2026-03-01', 'to' => '2026-03-31', 'efectivo' => 100, 'transferencia' => 100])
        ->and($months[5]['efectivo'])->toEqual(70);

    $sum = array_sum(array_column($months, 'efectivo')) + array_sum(array_column($months, 'transferencia'));
    expect((float) $sum)->toBe((float) PaymentTransaction::sum('amount'))
        ->and(dcCharts($this, $manager, 'range_collection=3')['collection_monthly'])->toHaveCount(3)
        ->and(dcCharts($this, $manager, 'range_collection=12')['collection_monthly'])->toHaveCount(12);
});

it('la variación compara el mismo tramo del mes anterior', function () {
    $d = rpDataset();
    rpPayment($d['m1'], $d['a'], '2026-03-25', 'realizado', 'efectivo');   // después del día 10: no entra en el tramo

    $trend = dcCharts($this, rpUser('manager'))['month_trend'];

    // Abril 1-10: 50 + 20 = 70. Marzo 1-10: 100.
    expect((float) $trend['current'])->toBe(70.0)->and((float) $trend['previous'])->toBe(100.0)
        ->and((float) $trend['change_percent'])->toBe(-30.0)->and($trend['daily'])->toHaveCount(10);
});

it('los pagos por día traen monto y cantidad', function () {
    rpDataset();

    $days = collect(dcCharts($this, rpUser('secretary'), 'range_days=30')['payments_daily'])->keyBy('date');

    expect($days)->toHaveCount(30)
        ->and($days['2026-04-02'])->toMatchArray(['amount' => 50, 'count' => 1])
        ->and($days['2026-04-03'])->toMatchArray(['amount' => 0, 'count' => 0]);
});

it('el avance de cobro coincide con PaymentBalances', function () {
    rpDataset();

    foreach (dcCharts($this, rpUser('manager'))['charge_progress'] as $row) {
        $totals = PaymentBalances::totals(Payment::query()->where('charge_id', $row['id']));
        expect((float) $row['charged'])->toBe($totals['charged'])
            ->and((float) $row['paid'])->toBe($totals['paid'])
            ->and((float) $row['balance'])->toBe($totals['balance']);
    }
    expect(Charge::count())->toBe(2);
});

it('los rangos inválidos caen al valor por defecto', function (string $query) {
    rpDataset();
    $admin = rpUser('admin');

    expect(dcProps($this, $admin, $query, 'charts,ranges')['ranges'])->toBe(['collection' => 6, 'days' => 14])
        ->and(dcCharts($this, $admin, $query)['payments_daily'])->toHaveCount(14);
})->with(['range_collection=999&range_days=abc', 'range_days[]=7', 'range_days=-7', 'range_days=7.0']);

it('las asignaciones por línea cuentan la línea completa una sola vez, con su etiqueta', function () {
    $d = rpDataset();
    $rows = [];
    foreach (['ida' => 'X', 'vuelta' => 'B'] as $direction => $name) {
        $rows[$direction] = Line::create(['name' => $name, 'direction' => $direction, 'color' => '0ea5e9', 'active' => true]);
    }
    LinePairing::link($rows['ida'], $rows['vuelta']);

    foreach ([[$rows['ida'], $d['m1'], '2026-04-09'], [$rows['vuelta'], $d['m2'], '2026-04-09'], [$rows['vuelta'], $d['m1'], '2026-04-10']] as [$line, $member, $date]) {
        Assignment::create(['line_id' => $line->id, 'member_id' => $member->id, 'date' => $date, 'status' => 'aprobado']);
    }

    $charts = dcCharts($this, rpUser('secretary'));

    expect($charts['assignments_by_line'])->toBe([['id' => $rows['ida']->id, 'label' => 'X/B', 'color' => '0ea5e9', 'total' => 3]])
        ->and(collect($charts['assignments_trend'])->pluck('total', 'date')->only(['2026-04-09', '2026-04-10'])->all())
        ->toBe(['2026-04-09' => 2, '2026-04-10' => 1]);
});

it('no supera 25 consultas calculando bloques y gráficos del rol con más contenido', function () {
    rpDataset();
    $admin = rpUser('admin');
    dcProps($this, $admin, '', 'blocks,charts');   // calienta la caché de permisos

    $queries = 0;
    DB::listen(function () use (&$queries) { $queries++; });
    $this->actingAs($admin)->get('/dashboard', [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'Dashboard', 'X-Inertia-Partial-Data' => 'blocks,charts',
    ])->assertOk();

    expect($queries)->toBeGreaterThan(0)->toBeLessThanOrEqual(25);
});

it('DemoDashboardSeeder solo corre en local, es repetible y no toca datos reales', function () {
    rpDataset();
    $line = Line::create(['name' => 'A', 'direction' => 'ida', 'color' => '000', 'active' => true]);
    $real = [Payment::count(), PaymentTransaction::count()];

    $this->seed(DemoDashboardSeeder::class);   // entorno testing: no hace nada
    expect(Payment::count())->toBe($real[0]);

    $this->app['env'] = 'local';
    $this->seed(DemoDashboardSeeder::class);
    $first = [Payment::count(), PaymentTransaction::count(), Assignment::count()];
    $this->seed(DemoDashboardSeeder::class);

    expect([Payment::count(), PaymentTransaction::count(), Assignment::count()])->toBe($first)
        ->and($first[0])->toBeGreaterThan($real[0])
        ->and(Payment::whereNull('observation')->count())->toBe($real[0])
        ->and($line->exists)->toBeTrue();
});
