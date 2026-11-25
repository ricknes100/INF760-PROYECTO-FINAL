<?php

use App\Models\Charge;
use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Support\AccountStatement;
use App\Support\AmountInWords;
use App\Support\ReceiptData;
use App\Support\ReceiptNumber;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Helpers/assignments.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function rcUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

/** Afiliado con usuario de rol member. */
function rcMember(): Member
{
    $member = makeEligibleMember();
    $member->user->assignRole('member');

    return $member;
}

function rcPayment(?Member $member = null, string $amount = '100.00', string $name = 'Cuota mensual'): Payment
{
    $member ??= rcMember();
    $charge = Charge::create(['name' => $name, 'description' => 'Cuota del mes', 'amount' => $amount]);

    return Payment::create([
        'member_id' => $member->id, 'charge_id' => $charge->id, 'amount' => $amount,
        'payment_method' => 'efectivo', 'date' => today()->toDateString(), 'status' => 'pendiente',
    ]);
}

/** Registra el pago completo por la ruta real y devuelve el movimiento creado. */
function rcRegister($test, Payment $payment, array $over = []): PaymentTransaction
{
    $test->actingAs(rcUser('secretary'))->postJson(route('payments.transactions.store', $payment), array_merge([
        'amount' => (string) $payment->amount, 'method' => 'efectivo', 'reference' => null,
        'date' => today()->toDateString(), 'observation' => null,
    ], $over))->assertOk();

    return $payment->transactions()->latest('id')->firstOrFail();
}

describe('monto en letras', function () {
    it('convierte cantidades', function (string|int|float $amount, string $expected) {
        expect(AmountInWords::bolivianos($amount))->toBe($expected);
    })->with([
        [0, 'Cero 00/100 bolivianos'],
        [1, 'Uno 00/100 bolivianos'],
        [15, 'Quince 00/100 bolivianos'],
        [21, 'Veintiuno 00/100 bolivianos'],
        [30, 'Treinta 00/100 bolivianos'],
        [60, 'Sesenta 00/100 bolivianos'],
        [99, 'Noventa y nueve 00/100 bolivianos'],
        [100, 'Cien 00/100 bolivianos'],
        [101, 'Ciento uno 00/100 bolivianos'],
        [500, 'Quinientos 00/100 bolivianos'],
        [999, 'Novecientos noventa y nueve 00/100 bolivianos'],
        [1000, 'Mil 00/100 bolivianos'],
        [1001, 'Mil uno 00/100 bolivianos'],
        [2500, 'Dos mil quinientos 00/100 bolivianos'],
        [21000, 'Veintiún mil 00/100 bolivianos'],
        [15000, 'Quince mil 00/100 bolivianos'],
        [101000, 'Ciento un mil 00/100 bolivianos'],
        [1000000, 'Un millón 00/100 bolivianos'],
        [2000001, 'Dos millones uno 00/100 bolivianos'],
        ['75.50', 'Setenta y cinco 50/100 bolivianos'],
        [0.05, 'Cero 05/100 bolivianos'],
        ['99.99', 'Noventa y nueve 99/100 bolivianos'],
        ['100.00', 'Cien 00/100 bolivianos'],
    ]);
});

describe('número de recibo', function () {
    it('es correlativo, único y con formato REC-AAAA-000001', function () {
        $numbers = collect(range(1, 4))
            ->map(fn () => rcRegister($this, rcPayment())->receipt_number)->all();

        $year = today()->format('Y');
        expect($numbers)->toBe([
            "REC-$year-000001", "REC-$year-000002", "REC-$year-000003", "REC-$year-000004",
        ])->and(PaymentTransaction::distinct()->count('receipt_number'))->toBe(4);
    });

    it('continúa el correlativo al cambiar de año, sin reiniciarlo', function () {
        $a = rcRegister($this, rcPayment(), ['date' => '2025-12-30']);
        $b = rcRegister($this, rcPayment(), ['date' => '2026-01-02']);
        $c = rcRegister($this, rcPayment(), ['date' => '2026-01-03']);

        expect($a->receipt_number)->toBe('REC-2025-000001')
            ->and($b->receipt_number)->toBe('REC-2026-000002')
            ->and($c->receipt_number)->toBe('REC-2026-000003');
    });

    it('un registro rechazado no consume número (sin saltos)', function () {
        $first = rcRegister($this, rcPayment());

        $bad = rcPayment();
        $this->actingAs(rcUser('secretary'))
            ->postJson(route('payments.transactions.store', $bad), ['amount' => '1', 'method' => 'efectivo', 'date' => today()->toDateString()])
            ->assertUnprocessable();

        $next = rcRegister($this, $bad);

        expect(substr($next->receipt_number, -6))->toBe('000002')
            ->and(substr($first->receipt_number, -6))->toBe('000001');
    });

    it('si la transacción se revierte, el contador también', function () {
        try {
            DB::transaction(function () {
                ReceiptNumber::next(today());
                throw new RuntimeException('falla');
            });
        } catch (RuntimeException) {
        }

        expect(DB::table('receipt_counters')->value('last_number') ?? 0)->toBe(0)
            ->and(DB::transaction(fn () => ReceiptNumber::next(today())))->toEndWith('000001');
    });

    it('no se puede generar fuera de una transacción', function () {
        // Pest envuelve la prueba en RefreshDatabase; se simula nivel 0 con rollback explícito.
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        expect(fn () => ReceiptNumber::next(today()))->toThrow(LogicException::class);
    });

    it('los movimientos no se eliminan ni se altera su monto o recibo', function () {
        $t = rcRegister($this, rcPayment());

        expect(fn () => $t->update(['amount' => '1.00']))->toThrow(LogicException::class)
            ->and(fn () => $t->update(['receipt_number' => 'REC-2026-999999']))->toThrow(LogicException::class)
            ->and(fn () => $t->delete())->toThrow(LogicException::class)
            ->and($t->fresh()->amount)->toBe('100.00');
    });
});

describe('recibo en PDF', function () {
    it('se devuelve como application/pdf', function () {
        $t = rcRegister($this, rcPayment());

        $response = $this->actingAs(rcUser('secretary'))->get(route('payment-transactions.receipt', $t));

        $response->assertOk();
        expect($response->headers->get('Content-Type'))->toStartWith('application/pdf')
            ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
    });

    it('la vista HTML muestra afiliado, concepto, monto, método y fecha', function () {
        $payment = rcPayment(null, '75.50', 'Cuota ñandú');
        $t = rcRegister($this, $payment, [
            'amount' => '75.50', 'method' => 'transferencia', 'reference' => 'TR-777',
            'date' => '2026-03-05', 'observation' => 'Pagó en oficina',
        ]);

        $html = view('pdf.receipt', ['r' => ReceiptData::for($t)])->render();

        $member = $payment->member->person;
        expect($html)
            ->toContain('Sindicato de Colectivos y Microbuses 16 de Noviembre')
            ->toContain('RECIBO N° '.$t->receipt_number)
            ->toContain($member->full_name)
            ->toContain($member->ci)
            ->toContain('Cuota ñandú')
            ->toContain('Cuota del mes')
            ->toContain('Bs 75.50')
            ->toContain('Setenta y cinco 50/100 bolivianos')
            ->toContain('Transferencia')
            ->toContain('TR-777')
            ->toContain('05/03/2026')
            ->toContain('Pagó en oficina')
            ->toContain('Saldo pendiente')
            ->toContain('Firma del afiliado');
    });

    it('el saldo pendiente tras el pago completo es cero', function () {
        $t = rcRegister($this, rcPayment());

        expect(ReceiptData::for($t)['balance_after'])->toBe('0.00');
    });
});

describe('autorización', function () {
    it('el afiliado abre sus recibos pero no los de otro (403)', function () {
        $mine = rcMember();
        $other = rcMember();
        $myReceipt = rcRegister($this, rcPayment($mine));
        $otherReceipt = rcRegister($this, rcPayment($other));

        $this->actingAs($mine->user)->get(route('payment-transactions.receipt', $myReceipt))->assertOk();
        $this->actingAs($mine->user)->get(route('payment-transactions.receipt', $otherReceipt))->assertForbidden();
    });

    it('el gerente, el secretario y el admin (payments.view) abren cualquier recibo', function (string $role) {
        $t = rcRegister($this, rcPayment());

        $this->actingAs(rcUser($role))->get(route('payment-transactions.receipt', $t))->assertOk();
    })->with(['manager', 'secretary', 'admin']);

    it('un usuario sin sesión es redirigido al login', function () {
        $t = rcRegister($this, rcPayment());
        $member = $t->payment->member;
        $this->app['auth']->forgetGuards();   // rcRegister dejó una sesión (actingAs); aquí no hay sesión

        $this->get(route('payment-transactions.receipt', $t))->assertRedirect('/login');
        $this->get(route('members.statement', $member))->assertRedirect('/login');
        $this->get(route('portal.statement'))->assertRedirect('/login');
    });

    it('el afiliado no puede pedir el estado de cuenta de otro (403)', function () {
        $mine = rcMember();
        $other = rcMember();

        $this->actingAs($mine->user)->get(route('members.statement', $other))->assertForbidden();
        $this->actingAs($mine->user)->get(route('members.statement', $mine))->assertForbidden();
    });

    it('el personal descarga el estado de cuenta de un afiliado en PDF', function () {
        $member = rcMember();
        rcRegister($this, rcPayment($member));

        $response = $this->actingAs(rcUser('secretary'))->get(route('members.statement', $member));

        $response->assertOk();
        expect($response->headers->get('Content-Type'))->toStartWith('application/pdf')
            ->and($response->headers->get('Content-Disposition'))->toContain('estado-de-cuenta-'.$member->person_id);
    });

    it('el afiliado descarga SU estado de cuenta, resuelto desde su sesión', function () {
        $member = rcMember();

        $response = $this->actingAs($member->user)->get(route('portal.statement'));

        $response->assertOk();
        expect($response->headers->get('Content-Type'))->toStartWith('application/pdf');
    });

    it('quien no es afiliado no usa el estado de cuenta del portal', function () {
        $this->actingAs(rcUser('secretary'))->get(route('portal.statement'))->assertForbidden();
    });
});

describe('estado de cuenta', function () {
    it('calcula cobrado, pagado y saldo desde los movimientos reales', function () {
        $member = rcMember();
        $paid = rcPayment($member, '100.00', 'Cuota A');
        rcRegister($this, $paid);
        $pending = rcPayment($member, '50.00', 'Cuota B');
        $partial = rcPayment($member, '80.00', 'Cuota C');

        // Movimiento menor al monto, armado a mano (la app no genera pagos parciales).
        PaymentTransaction::create([
            'receipt_number' => DB::transaction(fn () => ReceiptNumber::next(today())),
            'payment_id' => $partial->id, 'amount' => '20.00', 'method' => 'efectivo', 'date' => today(),
        ]);

        $s = AccountStatement::for($member);

        expect($s['totals'])->toBe(['charged' => 230.0, 'paid' => 120.0, 'balance' => 110.0])
            ->and(collect($s['items'])->pluck('paid', 'concept')->all())
            ->toBe(['Cuota A' => 100.0, 'Cuota B' => 0.0, 'Cuota C' => 20.0])
            ->and(collect($s['items'])->pluck('balance', 'concept')->all())
            ->toBe(['Cuota A' => 0.0, 'Cuota B' => 50.0, 'Cuota C' => 60.0])
            ->and($s['receipts'])->toHaveCount(2);
    });

    it('el portal muestra totales con lo realmente pagado y los recibos propios', function () {
        $mine = rcMember();
        $other = rcMember();
        $p1 = rcPayment($mine, '100.00', 'Cuota A');
        $t = rcRegister($this, $p1);
        rcPayment($mine, '40.00', 'Cuota B');
        rcRegister($this, rcPayment($other, '999.00', 'Ajena'));

        $this->actingAs($mine->user)->get('/my-account')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portal/Account')
                ->has('items', 2)
                ->has('receipts', 1)
                ->where('receipts.0.receipt_number', $t->receipt_number)
                ->where('totals.charged', 140)
                ->where('totals.paid', 100)
                ->where('totals.balance', 40)
            );
    });
});
