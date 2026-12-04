<?php

use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

require_once __DIR__.'/../Helpers/assignments.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function ptUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

function ptPayment(string $amount = '100.00'): Payment
{
    $charge = Charge::create(['name' => 'Cuota '.uniqid(), 'amount' => $amount]);
    $member = makeEligibleMember();

    return Payment::create([
        'member_id' => $member->id, 'charge_id' => $charge->id, 'amount' => $amount,
        'payment_method' => 'efectivo', 'date' => today()->toDateString(), 'status' => 'pendiente',
    ]);
}

function ptBody(array $over = []): array
{
    return array_merge([
        'amount' => '100.00', 'method' => 'efectivo', 'reference' => null,
        'date' => today()->toDateString(), 'observation' => null,
    ], $over);
}

function ptPost($test, User $user, Payment $payment, array $body)
{
    return $test->actingAs($user)->postJson(route('payments.transactions.store', $payment), $body);
}

describe('registro de pagos', function () {
    it('registra un pago completo en efectivo', function () {
        $payment = ptPayment();

        ptPost($this, ptUser('secretary'), $payment, ptBody(['observation' => 'Recibo 1']))
            ->assertOk()->assertJsonPath('message', 'Pago registrado correctamente.');

        $payment->refresh();
        expect($payment->status)->toBe('realizado')
            ->and($payment->paid_amount)->toBe('100.00')
            ->and($payment->balance)->toBe('0.00')
            ->and($payment->payment_method)->toBe('efectivo');

        $t = $payment->transactions()->first();
        expect($t->method)->toBe('efectivo')->and($t->reference)->toBeNull()
            ->and($t->observation)->toBe('Recibo 1');
    });

    it('registra un pago por transferencia con comprobante y guarda quién lo registró', function () {
        $payment = ptPayment('75.50');
        $admin = ptUser('admin');

        ptPost($this, $admin, $payment, ptBody(['amount' => '75.50', 'method' => 'transferencia', 'reference' => 'TR-12345']))
            ->assertOk();

        $t = $payment->transactions()->first();
        expect($t->method)->toBe('transferencia')->and($t->reference)->toBe('TR-12345')
            ->and($t->registered_by)->toBe($admin->id)
            ->and($payment->fresh()->status)->toBe('realizado')
            ->and($payment->fresh()->payment_method)->toBe('transferencia');
    });

    it('antes de pagar el saldo es el monto completo y el estado es pendiente', function () {
        $payment = ptPayment('100.00');

        expect($payment->status)->toBe('pendiente')
            ->and($payment->paid_amount)->toBe('0.00')
            ->and($payment->balance)->toBe('100.00');
    });

    it('rechaza un monto menor o mayor al del pago (no hay pagos parciales)', function (string $amount) {
        $payment = ptPayment('100.00');

        ptPost($this, ptUser('secretary'), $payment, ptBody(['amount' => $amount]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'El monto debe ser igual al monto del pago (Bs. 100.00).');

        expect($payment->transactions()->count())->toBe(0)
            ->and($payment->fresh()->status)->toBe('pendiente');
    })->with(['menor' => '50.00', 'mayor' => '150.00']);

    it('rechaza monto cero o negativo', function (string $amount) {
        $payment = ptPayment();

        ptPost($this, ptUser('secretary'), $payment, ptBody(['amount' => $amount]))
            ->assertUnprocessable()->assertJsonValidationErrors('amount');

        expect($payment->transactions()->count())->toBe(0);
    })->with(['cero' => '0', 'negativo' => '-5']);

    it('rechaza una transferencia sin comprobante', function () {
        $payment = ptPayment();

        ptPost($this, ptUser('secretary'), $payment, ptBody(['method' => 'transferencia']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.reference.0', 'El número de comprobante es obligatorio en una transferencia.');
    });

    it('rechaza un método inválido', function () {
        ptPost($this, ptUser('secretary'), ptPayment(), ptBody(['method' => 'cheque']))
            ->assertUnprocessable()
            ->assertJsonPath('errors.method.0', 'El método de pago debe ser efectivo o transferencia.');
    });

    it('rechaza una fecha futura', function () {
        ptPost($this, ptUser('secretary'), ptPayment(), ptBody(['date' => today()->addDay()->toDateString()]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.date.0', 'La fecha del pago no puede ser futura.');
    });

    it('rechaza una observación de más de 100 caracteres', function () {
        ptPost($this, ptUser('secretary'), ptPayment(), ptBody(['observation' => str_repeat('a', 101)]))
            ->assertUnprocessable()->assertJsonValidationErrors('observation');
    });

    it('un doble envío no duplica el movimiento', function () {
        $payment = ptPayment();
        $user = ptUser('secretary');

        ptPost($this, $user, $payment, ptBody())->assertOk();
        ptPost($this, $user, $payment, ptBody())
            ->assertUnprocessable()
            ->assertJsonPath('errors.amount.0', 'Este pago ya fue registrado.');

        expect(PaymentTransaction::where('payment_id', $payment->id)->count())->toBe(1);
    });
});

describe('permisos', function () {
    it('el afiliado y el gerente no pueden registrar pagos', function (string $role) {
        $payment = ptPayment();

        ptPost($this, ptUser($role), $payment, ptBody())->assertForbidden();

        expect($payment->transactions()->count())->toBe(0)
            ->and($payment->fresh()->status)->toBe('pendiente');
    })->with(['afiliado' => 'member', 'gerente' => 'manager']);

    it('el historial exige payments.view: el secretario sí; el gerente y el afiliado no', function () {
        $payment = ptPayment();
        ptPost($this, ptUser('secretary'), $payment, ptBody(['method' => 'transferencia', 'reference' => 'TR-9']))->assertOk();

        $this->actingAs(ptUser('manager'))
            ->getJson(route('payments.transactions.index', $payment))->assertForbidden();

        $this->actingAs(ptUser('secretary'))
            ->getJson(route('payments.transactions.index', $payment))
            ->assertOk()
            ->assertJsonPath('0.reference', 'TR-9')
            ->assertJsonPath('0.registered_by_name', fn ($name) => is_string($name));

        $this->actingAs(ptUser('member'))
            ->getJson(route('payments.transactions.index', $payment))->assertForbidden();
    });

    it('un invitado es redirigido al login', function () {
        $this->postJson(route('payments.transactions.store', ptPayment()), ptBody())->assertUnauthorized();
    });

    it('el listado de pagos de un cobro incluye pagado, saldo y apellido materno', function () {
        $payment = ptPayment();
        ptPost($this, ptUser('secretary'), $payment, ptBody())->assertOk();

        $this->actingAs(ptUser('secretary'))
            ->getJson(route('charges.payments', $payment->charge_id))
            ->assertOk()
            ->assertJsonPath('0.paid_amount', '100.00')
            ->assertJsonPath('0.balance', '0.00')
            ->assertJsonPath('0.status', 'realizado')
            ->assertJsonPath('0.member.person.second_surname', 'B');
    });
});
