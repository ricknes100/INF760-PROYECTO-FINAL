<?php

use App\Models\Assignment;
use App\Models\Charge;
use App\Models\Line;
use App\Models\Minute;
use App\Models\PaymentTransaction;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Helpers/reports.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    // Reloj fijo (hora de La Paz) para que "hoy" y "este mes" sean deterministas.
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'America/La_Paz'));
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Datos conocidos para el dashboard (hoy = 2026-11-25), sobre rpDataset():
 *  - pC  m1 / Cuota C (30)  pendiente, sin pagos
 *  - pC2 m2 / Cuota C (30)  realizado hoy, efectivo
 *  - pD  m1 / Cuota D (40)  realizado el 2026-11-01, efectivo
 * Cobrado 450 · pagado 340 · saldo 110 (24,4 %) · con saldo: p3, p5, pC (50 + 30 + 30).
 */
function dbData(): array
{
    $d = rpDataset();
    $c = Charge::create(['name' => 'Cuota C', 'description' => null, 'amount' => 30]);
    $dd = Charge::create(['name' => 'Cuota D', 'description' => null, 'amount' => 40]);

    rpPayment($d['m1'], $c, '2026-11-20', 'pendiente');
    rpPayment($d['m2'], $c, '2026-11-25', 'realizado', 'efectivo');
    $d['pD'] = rpPayment($d['m1'], $dd, '2026-11-01', 'realizado', 'efectivo');

    $line = Line::create(['name' => 'A', 'direction' => 'ida', 'color' => '0ea5e9', 'active' => true]);
    $other = Line::create(['name' => 'B', 'direction' => 'ida', 'color' => 'f43f5e', 'active' => true]);
    foreach ([[$line, $d['m1'], 'aprobado'], [$other, $d['m2'], 'aprobado'], [$other, $d['m3'], 'cancelado']] as [$l, $m, $status]) {
        Assignment::create(['line_id' => $l->id, 'member_id' => $m->id, 'date' => '2026-11-25', 'status' => $status]);
    }

    foreach (['Acta uno' => '2026-11-10', 'Acta dos' => '2026-11-20'] as $title => $date) {
        Minute::create(['date' => $date, 'type' => 'ordinaria', 'title' => $title, 'file_path' => "minutes/$title.pdf",
            'file_name' => "$title.pdf", 'file_format' => 'pdf', 'file_size' => 10]);
    }

    return $d + ['lineA' => $line];
}

function dbBlocks($test, User $user): array
{
    $response = $test->actingAs($user)->get('/dashboard')->assertOk();

    return [$response->viewData('page')['props'], $response];
}

// ---------------------------------------------------------------------------
// Cada rol recibe SOLO sus bloques
// ---------------------------------------------------------------------------

describe('bloques por rol', function () {
    it('el admin recibe los bloques de administración (sin informes ni datos de afiliado)', function () {
        dbData();

        [$props] = dbBlocks($this, rpUser('admin'));

        expect(array_keys($props['blocks']))->toEqualCanonicalizing([
            'members', 'pending_charges', 'payments_today', 'assignments_today', 'minutes_recent', 'users',
        ])
            ->and($props['blocks']['members'])->toBe(['active' => 2, 'inactive' => 1, 'suspended' => 1])
            ->and($props['blocks']['pending_charges'])->toBe(['count' => 3, 'amount' => 110.0])
            ->and($props['blocks']['payments_today'])->toBe(['count' => 1, 'amount' => 30.0])
            ->and($props['blocks']['assignments_today'])->toBe(['count' => 2, 'date' => '2026-11-25'])
            ->and(collect($props['blocks']['minutes_recent'])->pluck('title')->all())->toBe(['Acta dos', 'Acta uno']);

        // Usuarios: activos por rol e inactivos (el admin no tiene reports.view: sin recaudación, morosidad ni informes).
        expect($props['blocks']['users']['active'])->toBe(User::where('active', true)->count())
            ->and($props['blocks']['users']['inactive'])->toBe(0)
            ->and($props['blocks']['users']['by_role'])->toHaveKeys(['admin', 'manager', 'secretary', 'member'])
            ->and($props['blocks']['users']['by_role']['member'])->toBe(User::role('member')->where('active', true)->count())
            ->and($props['blocks']['users']['by_role']['admin'])->toBe(User::role('admin')->where('active', true)->count())
            ->and($props['blocks'])->not->toHaveKeys(['month_collection', 'delinquency', 'shortcuts', 'account', 'my_line', 'my_receipts'])
            ->and(json_encode($props['blocks']))->not->toContain('/reports');
    });

    it('el gerente recibe recaudación, morosidad, actas e informes (según sus permisos)', function () {
        dbData();

        [$props, $response] = dbBlocks($this, rpUser('manager'));

        expect(array_keys($props['blocks']))->toEqualCanonicalizing(['month_collection', 'delinquency', 'minutes_recent', 'shortcuts'])
            ->and($props['blocks']['month_collection'])->toBe(['amount' => 70.0, 'count' => 2])
            ->and($props['blocks']['delinquency']['percent'])->toBe(24.4)
            ->and(collect($props['blocks']['shortcuts'])->pluck('tab')->all())->toBe(['payments', 'members', 'assignments']);

        // Sin datos de afiliados ni asignaciones, y las actas nunca llevan la ruta del archivo.
        expect(json_encode($props['blocks']))->not->toContain('file_path')->not->toContain('minutes/Acta')
            ->and($props['blocks'])->not->toHaveKeys(['members', 'assignments_today', 'pending_charges', 'users', 'account']);
    });

    it('el secretario recibe afiliados, cobros pendientes, pagos de hoy y asignaciones, pero no actas ni informes', function () {
        dbData();

        [$props] = dbBlocks($this, rpUser('secretary'));

        expect(array_keys($props['blocks']))->toEqualCanonicalizing(['members', 'pending_charges', 'payments_today', 'assignments_today'])
            ->and($props['blocks']['members'])->toBe(['active' => 2])   // sin inactivos ni suspendidos (solo el admin)
            ->and($props['blocks']['pending_charges'])->toBe(['count' => 3, 'amount' => 110.0])
            ->and($props['blocks']['payments_today'])->toBe(['count' => 1, 'amount' => 30.0])
            ->and($props['blocks']['assignments_today']['count'])->toBe(2)
            ->and($props['blocks'])->not->toHaveKeys(['minutes_recent', 'shortcuts', 'month_collection', 'delinquency', 'users']);

        $json = json_encode($props);
        expect($json)->not->toContain('Acta uno')->not->toContain('Acta dos')->not->toContain('file_path')
            ->and($json)->not->toContain('/reports');
    });

    it('el afiliado recibe SOLO lo suyo: saldo, línea de hoy y sus recibos', function () {
        $d = dbData();
        $d['m1']->user->assignRole('member');

        [$props] = dbBlocks($this, $d['m1']->user);

        expect(array_keys($props['blocks']))->toEqualCanonicalizing(['account', 'my_line', 'my_receipts'])
            // m1: cobrado 100 + 50 + 30 + 40 = 220; pagado 100 + 40 = 140; saldo 80.
            ->and($props['blocks']['account'])->toBe(['charged' => 220.0, 'paid' => 140.0, 'balance' => 80.0])
            ->and($props['blocks']['my_line'])->toBe(['label' => 'A', 'color' => '0ea5e9'])
            ->and($props['blocks']['my_receipts'])->toHaveCount(2)
            ->and(collect($props['blocks']['my_receipts'])->pluck('id')->sort()->values()->all())
            ->toBe(PaymentTransaction::whereIn('payment_id', $d['m1']->payments()->pluck('id'))->pluck('id')->sort()->values()->all());
    });

    it('el afiliado jamás recibe datos de otro afiliado ni totales generales', function () {
        $d = dbData();
        $d['m1']->user->assignRole('member');

        [$props] = dbBlocks($this, $d['m1']->user);
        $json = json_encode($props['blocks']);

        // Nada de m2/m3/m4 (nombres, CI), ni de los totales del sindicato (cobrado 450, pagado 340, 24.4 %, actas).
        expect($json)->not->toContain('Quispe')->not->toContain('Rosa')->not->toContain('1000002')->not->toContain('1000003')
            ->and($json)->not->toContain('450')->not->toContain('340')->not->toContain('24.4')
            ->and($json)->not->toContain('Acta')->not->toContain('file_path')
            ->and($props['blocks'])->not->toHaveKeys(['members', 'pending_charges', 'payments_today', 'month_collection', 'delinquency', 'assignments_today', 'minutes_recent', 'users', 'shortcuts']);

        // Los recibos son solo de sus pagos.
        $ownTx = PaymentTransaction::whereIn('payment_id', $d['m1']->payments()->pluck('id'))->pluck('receipt_number')->all();
        expect(collect($props['blocks']['my_receipts'])->pluck('receipt_number')->sort()->values()->all())->toBe(collect($ownTx)->sort()->values()->all());
    });

    it('otro afiliado ve sus propios números, distintos de los de m1', function () {
        $d = dbData();
        $d['m2']->user->assignRole('member');

        [$props] = dbBlocks($this, $d['m2']->user);

        // m2: cobrado 100 + 50 + 30 = 180; pagado 100 + 20 + 30 = 150; saldo 30.
        expect($props['blocks']['account'])->toBe(['charged' => 180.0, 'paid' => 150.0, 'balance' => 30.0])
            ->and($props['blocks']['my_line'])->toBe(['label' => 'B', 'color' => 'f43f5e']);
    });

    it('un afiliado sin línea hoy recibe my_line en null', function () {
        $d = dbData();
        $d['m4']->user->assignRole('member');

        [$props] = dbBlocks($this, $d['m4']->user);

        expect($props['blocks']['my_line'])->toBeNull()->and($props['blocks']['my_receipts'])->toBe([]);
    });

    it('un invitado es redirigido al login', function () {
        $this->get('/dashboard')->assertRedirect('/login');
    });

    it('las props de nivel superior son solo blocks y today (más las compartidas)', function () {
        dbData();

        [$props] = dbBlocks($this, rpUser('secretary'));

        expect($props)->toHaveKeys(['blocks', 'today', 'auth'])
            ->and($props['today'])->toBe('2026-11-25');
    });

    it('el dashboard no genera consultas N+1 al crecer los datos', function () {
        $d = dbData();
        $admin = rpUser('admin');

        $count = function () use ($admin) {
            $this->actingAs($admin)->get('/dashboard')->assertOk();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($admin)->get('/dashboard')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $few = $count();
        $c = Charge::create(['name' => 'Cuota E', 'description' => null, 'amount' => 5]);
        foreach (range(1, 20) as $i) {
            rpPayment($d['m1'], $c, '2026-11-25', 'realizado', 'efectivo');
        }

        expect($count())->toBe($few);
    });
});
