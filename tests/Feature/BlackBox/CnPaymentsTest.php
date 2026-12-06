<?php

use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentTransaction;

require_once __DIR__.'/../../Helpers/blackbox.php';
require_once __DIR__.'/../../Helpers/assignments.php';

const CN_PAYMENTS = 'Cobros y pagos';

beforeEach(function () {
    cnSetup();
    $this->secretary = cnUser('secretary');
    $this->member = makeEligibleMember();
});

/** Cobro de $amount con su pago pendiente para el afiliado. */
function cnPayment(float $amount = 100.00): Payment
{
    static $n = 0;
    $n++;
    $charge = Charge::create(['name' => "Cuota BB $n", 'description' => 'bb', 'amount' => $amount]);

    return Payment::create([
        'member_id' => test()->member->id, 'charge_id' => $charge->id, 'amount' => $amount,
        'payment_method' => 'efectivo', 'date' => today()->toDateString(), 'status' => 'pendiente',
    ]);
}

function cnPay(Payment $payment, array $over = [], $actor = null)
{
    return ($actor ?? test()->secretary) ? test()->actingAs($actor ?? test()->secretary)->postJson("/payments/{$payment->id}/transactions", $over + [
        'amount' => (string) $payment->amount, 'method' => 'efectivo', 'date' => today()->toDateString(),
    ]) : null;
}

function cnPayResult($response): array
{
    return ['status' => $response->getStatusCode(), 'errors' => array_keys($response->json('errors') ?? [])];
}

dataset('cn_pay_amount', [
    'CN-141 monto exacto (100)' => ['CN-141', 'Partición de equivalencia (válida)', 'monto = monto del cobro (100.00)', '100.00', 'ok'],
    'CN-142 monto 0' => ['CN-142', 'Valores límite', 'monto 0', '0', ['amount']],
    'CN-143 monto 0.01 (parcial)' => ['CN-143', 'Valores límite', 'monto 0.01 (menor al cobro: pago parcial)', '0.01', ['amount']],
    'CN-144 monto negativo' => ['CN-144', 'Partición de equivalencia (inválida)', 'monto -50', '-50', ['amount']],
    'CN-145 pago parcial' => ['CN-145', 'Partición de equivalencia (regla de negocio)', 'monto 60 de un cobro de 100', '60', ['amount']],
    'CN-146 99.99 (límite -1 centavo)' => ['CN-146', 'Valores límite', 'monto 99.99', '99.99', ['amount']],
    'CN-147 100.01 (límite +1 centavo)' => ['CN-147', 'Valores límite', 'monto 100.01 (mayor al saldo)', '100.01', ['amount']],
    'CN-148 mayor al saldo' => ['CN-148', 'Partición de equivalencia (inválida)', 'monto 500 de un cobro de 100', '500', ['amount']],
    'CN-149 tres decimales' => ['CN-149', 'Valores límite', 'monto 100.001', '100.001', ['amount']],
    'CN-150 no numérico' => ['CN-150', 'Partición de equivalencia (inválida)', 'monto "cien"', 'cien', ['amount']],
    'CN-151 vacío' => ['CN-151', 'Valores límite', 'monto vacío', '', ['amount']],
]);

it('valida el monto del pago (sin pagos parciales)', function (string $id, string $technique, string $input, string $amount, array|string $expect) {
    $payment = cnPayment(100.00);

    $r = cnPayResult(cnPay($payment, ['amount' => $amount]));

    cnVerdict(CN_PAYMENTS, $technique, $id, $input, $expect, $r);
    expect(PaymentTransaction::count())->toBe($expect === 'ok' ? 1 : 0);
})->with('cn_pay_amount');

dataset('cn_pay_fields', [
    'CN-152 método transferencia con comprobante' => ['CN-152', 'Tabla de decisión', 'transferencia con referencia', ['method' => 'transferencia', 'reference' => 'TRX-1'], 'ok'],
    'CN-153 transferencia sin comprobante' => ['CN-153', 'Tabla de decisión', 'transferencia sin referencia', ['method' => 'transferencia', 'reference' => ''], ['reference']],
    'CN-154 efectivo sin comprobante' => ['CN-154', 'Tabla de decisión', 'efectivo sin referencia', ['method' => 'efectivo', 'reference' => ''], 'ok'],
    'CN-155 método inválido' => ['CN-155', 'Partición de equivalencia (inválida)', 'método "tarjeta"', ['method' => 'tarjeta'], ['method']],
    'CN-156 referencia de 50 (límite)' => ['CN-156', 'Valores límite', 'referencia de 50 caracteres', ['method' => 'transferencia', 'reference' => 'R50'], 'ok'],
    'CN-157 referencia de 51 (límite +1)' => ['CN-157', 'Valores límite', 'referencia de 51 caracteres', ['method' => 'transferencia', 'reference' => 'R51'], ['reference']],
    'CN-158 fecha de hoy' => ['CN-158', 'Valores límite', 'fecha = hoy', ['date' => 'HOY'], 'ok'],
    'CN-159 fecha de mañana' => ['CN-159', 'Valores límite', 'fecha = mañana (futura)', ['date' => 'MANANA'], ['date']],
    'CN-160 fecha de ayer' => ['CN-160', 'Valores límite', 'fecha = ayer', ['date' => 'AYER'], 'ok'],
    'CN-161 fecha inválida' => ['CN-161', 'Partición de equivalencia (inválida)', 'fecha "31/31/2026"', ['date' => '31/31/2026'], ['date']],
    'CN-162 observación de 100 (límite)' => ['CN-162', 'Valores límite', 'observación de 100 caracteres', ['observation' => 'O100'], 'ok'],
    'CN-163 observación de 101 (límite +1)' => ['CN-163', 'Valores límite', 'observación de 101 caracteres', ['observation' => 'O101'], ['observation']],
]);

it('valida método, comprobante, fecha y observación del pago', function (string $id, string $technique, string $input, array $over, array|string $expect) {
    $over = array_map(fn ($v) => match ($v) {
        'R50' => str_repeat('R', 50), 'R51' => str_repeat('R', 51), 'O100' => str_repeat('O', 100), 'O101' => str_repeat('O', 101),
        'HOY' => today()->toDateString(), 'MANANA' => today()->addDay()->toDateString(), 'AYER' => today()->subDay()->toDateString(),
        default => $v,
    }, $over);

    cnVerdict(CN_PAYMENTS, $technique, $id, $input, $expect, cnPayResult(cnPay(cnPayment(), $over)));
})->with('cn_pay_fields');

it('CN-164 doble pago de la misma cuota', function () {
    $payment = cnPayment();
    $first = cnPayResult(cnPay($payment));
    $second = cnPayResult(cnPay($payment));

    cnCheck(CN_PAYMENTS, 'Partición de equivalencia (regla de negocio)', 'CN-164', 'pagar dos veces el mismo cobro',
        '1.º aceptado y 2.º rechazado (amount) con un solo movimiento', 'HTTP '.$first['status'].' / '.cnOutcome($second).'; movimientos='.PaymentTransaction::count(),
        $first['status'] === 200 && in_array('amount', $second['errors'], true) && PaymentTransaction::count() === 1);
});

it('CN-165 el pago deja el cobro «realizado» y numera el recibo correlativamente', function () {
    $a = cnPayment();
    $b = cnPayment();
    cnPay($a);
    cnPay($b);

    $numbers = PaymentTransaction::orderBy('id')->pluck('receipt_number')->all();
    $year = today()->format('Y');
    cnCheck(CN_PAYMENTS, 'Partición de equivalencia (regla de negocio)', 'CN-165', 'dos pagos seguidos', "REC-$year-000001 y REC-$year-000002, cobros realizados",
        implode(' y ', $numbers).'; estados='.implode(',', [$a->fresh()->status, $b->fresh()->status]),
        $numbers === ["REC-$year-000001", "REC-$year-000002"] && $a->fresh()->status === 'realizado' && $b->fresh()->status === 'realizado');
});

it('roles sin payments.create no registran pagos', function (string $role, string $id) {
    $payment = cnPayment();
    $r = cnPay($payment, [], cnUser($role));

    cnCheck(CN_PAYMENTS, 'Partición de equivalencia (rol)', $id, "rol $role registra un pago", 'HTTP 403 y sin movimientos', 'HTTP '.$r->getStatusCode().'; movimientos='.PaymentTransaction::count(),
        $r->getStatusCode() === 403 && PaymentTransaction::count() === 0);
})->with([['manager', 'CN-166'], ['member', 'CN-167']]);

// --- Cobros (POST /charges): el cobro genera un pago pendiente por cada afiliado activo ---

function cnPostCharge(array $payload): array
{
    return cnResult(test()->actingAs(test()->secretary)->from('/charges')->post('/charges', $payload));
}

dataset('cn_charge', [
    'CN-168 cobro válido' => ['CN-168', 'Partición de equivalencia (válida)', 'concepto y monto 75.50', ['name' => 'Cuota', 'amount' => '75.50'], 'ok'],
    'CN-169 monto 0' => ['CN-169', 'Valores límite', 'monto del cobro 0', ['name' => 'Cuota', 'amount' => '0'], ['amount']],
    'CN-170 monto negativo' => ['CN-170', 'Partición de equivalencia (inválida)', 'monto del cobro -10', ['name' => 'Cuota', 'amount' => '-10'], ['amount']],
    'CN-171 monto 0.01' => ['CN-171', 'Valores límite', 'monto del cobro 0.01', ['name' => 'Cuota', 'amount' => '0.01'], 'ok'],
    'CN-172 monto no numérico' => ['CN-172', 'Partición de equivalencia (inválida)', 'monto "abc"', ['name' => 'Cuota', 'amount' => 'abc'], ['amount']],
    'CN-173 sin concepto' => ['CN-173', 'Partición de equivalencia (inválida)', 'concepto vacío', ['name' => '', 'amount' => '10'], ['name']],
    'CN-174 concepto de 50 (límite de la columna)' => ['CN-174', 'Valores límite', 'concepto de 50 caracteres (columna string(50))', ['name' => 'N50', 'amount' => '10'], 'ok'],
    'CN-175 concepto de 51 (límite +1)' => ['CN-175', 'Valores límite', 'concepto de 51 caracteres (columna string(50))', ['name' => 'N51', 'amount' => '10'], ['name']],
    'CN-176 monto con tres decimales' => ['CN-176', 'Valores límite', 'monto 10.005', ['name' => 'Cuota', 'amount' => '10.005'], ['amount']],
    'CN-177 monto desmedido' => ['CN-177', 'Valores límite', 'monto 1 000 000 (columna decimal(8,2): máximo 999 999,99)', ['name' => 'Cuota', 'amount' => '1000000'], ['amount']],
]);

it('valida el alta de cobros', function (string $id, string $technique, string $input, array $payload, array|string $expect) {
    $payload['name'] = match ($payload['name']) { 'N50' => str_repeat('N', 50), 'N51' => str_repeat('N', 51), default => $payload['name'] };

    cnVerdict(CN_PAYMENTS, $technique, $id, $input, $expect, cnPostCharge($payload));
})->with('cn_charge');

it('CN-178 un cobro nuevo genera un pago pendiente solo para afiliados activos', function () {
    makeEligibleMember('inactivo');
    makeEligibleMember('suspendido');
    cnPostCharge(['name' => 'Aporte', 'amount' => '50']);

    $charge = Charge::where('name', 'Aporte')->first();
    $count = $charge ? Payment::where('charge_id', $charge->id)->count() : -1;
    cnCheck(CN_PAYMENTS, 'Tabla de decisión', 'CN-178', '3 afiliados: activo, inactivo y suspendido', '1 pago pendiente (solo el activo)', "$count pago(s)", $count === 1);
});
