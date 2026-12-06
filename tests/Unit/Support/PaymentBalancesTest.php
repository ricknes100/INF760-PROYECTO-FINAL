<?php

use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Support\AccountStatement;
use App\Support\PaymentBalances;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);
require_once __DIR__.'/../../Helpers/assignments.php';

test('UT-PaymentBalances: balance() = monto − pagado, nunca negativo, con redondeo a 2 decimales', function ($amount, $paid, float $expected) {
    expect(PaymentBalances::balance($amount, $paid))->toBe($expected);
})->with([
    'sin pagos' => [100, 0, 100.0],
    'parcial' => [100, 40, 60.0],
    'exacto' => [100, 100, 0.0],
    'pagado de más (no negativo)' => [100, 150, 0.0],
    'texto decimal' => ['100.00', '0.01', 99.99],
    'redondeo' => [10.10, 0.1, 10.0],
    'monto cero' => [0, 0, 0.0],
]);

test('UT-PaymentBalances: balanceSql contiene la fórmula con CASE y la subconsulta de pagado', function () {
    expect(PaymentBalances::balanceSql())->toContain('CASE WHEN')->toContain('payment_transactions')
        ->and(PaymentBalances::PAID_SQL)->toContain('COALESCE(SUM(pt.amount), 0)');
});

/** Pago de $amount con movimientos $paid (lista de montos). */
function balPayment(\App\Models\Member $member, float $amount, array $paid = [], string $name = 'Cuota'): Payment
{
    static $n = 0;
    $n++;
    $charge = Charge::create(['name' => "$name $n", 'description' => 'd', 'amount' => $amount]);
    $payment = Payment::create([
        'member_id' => $member->id, 'charge_id' => $charge->id, 'amount' => $amount,
        'payment_method' => 'efectivo', 'date' => '2026-03-01', 'status' => 'pendiente',
    ]);
    foreach ($paid as $i => $p) {
        PaymentTransaction::create([
            'receipt_number' => "REC-2026-9$n$i", 'payment_id' => $payment->id, 'amount' => $p,
            'method' => 'efectivo', 'date' => '2026-03-02',
        ]);
    }

    return $payment;
}

test('UT-PaymentBalances: totals() suma en la base: cobrado, pagado y saldo (saldo sin negativos)', function () {
    $member = makeEligibleMember();
    balPayment($member, 100, []);            // saldo 100
    balPayment($member, 100, [30, 20]);      // pagado 50, saldo 50
    balPayment($member, 50, [50]);           // saldo 0
    balPayment($member, 40, [60]);           // pagado de más: saldo 0, pagado 60

    $totals = PaymentBalances::totals(Payment::query());

    expect($totals)->toBe(['count' => 4, 'charged' => 290.0, 'paid' => 160.0, 'balance' => 150.0]);
});

test('UT-PaymentBalances: totals() de una consulta vacía devuelve ceros', function () {
    expect(PaymentBalances::totals(Payment::query()))->toBe(['count' => 0, 'charged' => 0.0, 'paid' => 0.0, 'balance' => 0.0]);
});

test('UT-PaymentBalances: withPaid agrega paid_amount y el accessor del modelo coincide', function () {
    $member = makeEligibleMember();
    $p = balPayment($member, 80, [10, 5.5]);

    $row = PaymentBalances::withPaid(Payment::query())->find($p->id);

    expect((float) $row->paid_amount)->toBe(15.5)->and($row->balance)->toBe('64.50');
});

test('UT-AccountStatement: un afiliado sin cobros tiene todo en cero', function () {
    $member = makeEligibleMember();

    $s = AccountStatement::for($member);

    expect($s['items'])->toBe([])->and($s['receipts'])->toBe([])
        ->and($s['totals'])->toBe(['charged' => 0.0, 'paid' => 0.0, 'balance' => 0.0])
        ->and($s['member']['ci'])->toBe($member->person_id);
});

test('UT-AccountStatement: totales desde los movimientos y recibos solo del afiliado', function () {
    $member = makeEligibleMember();
    $other = makeEligibleMember();
    balPayment($member, 100, [40], 'Aporte');
    balPayment($member, 60, [60], 'Multa');
    balPayment($other, 999, [999], 'Ajeno');

    $s = AccountStatement::for($member);

    expect($s['items'])->toHaveCount(2)
        ->and($s['totals'])->toBe(['charged' => 160.0, 'paid' => 100.0, 'balance' => 60.0])
        ->and($s['receipts'])->toHaveCount(2)
        ->and(collect($s['receipts'])->pluck('amount')->all())->toBe([40.0, 60.0])
        ->and($s['items'][0]['balance'])->toBe(60.0)
        ->and($s['items'][1]['balance'])->toBe(0.0)
        ->and($s['receipts'][0])->toHaveKeys(['id', 'receipt_number', 'date', 'concept', 'amount', 'method', 'reference'])
        ->and($s['member']['name'])->toBe($member->person->full_name);
});
