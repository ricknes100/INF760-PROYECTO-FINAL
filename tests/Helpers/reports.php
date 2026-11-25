<?php

use App\Models\Charge;
use App\Models\License;
use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Person;
use App\Models\User;
use App\Models\Vehicle;

function rpUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

function rpMember(string $ci, string $name, string $first, string $second, string $status = 'activo', int $vehicles = 1, ?string $phone = '70000000'): Member
{
    $person = Person::create(['ci' => $ci, 'name' => $name, 'first_surname' => $first, 'second_surname' => $second, 'phone' => $phone]);
    $license = License::create(['license_number' => "L$ci", 'expiration_date' => '2030-06-30']);
    $member = Member::create([
        'person_id' => $person->ci, 'user_id' => User::factory()->create()->id, 'license_id' => $license->license_number,
        'birth_date' => '1980-01-01', 'affiliation_date' => '2020-02-15', 'status' => $status,
    ]);
    for ($i = 1; $i <= $vehicles; $i++) {
        Vehicle::create(['member_id' => $member->id, 'plate' => "P$ci-$i", 'brand' => 'Toyota', 'model' => '2015', 'ruat' => "R$ci-$i", 'available' => true]);
    }

    return $member;
}

function rpPayment(Member $member, Charge $charge, string $date, string $status, ?string $method = null, ?float $paid = null): Payment
{
    $payment = Payment::create([
        'member_id' => $member->id, 'charge_id' => $charge->id, 'amount' => $charge->amount,
        'payment_method' => $method ?? 'efectivo', 'date' => $date, 'status' => $status,
    ]);

    if ($method !== null) {
        static $n = 0;
        $n++;
        PaymentTransaction::create([
            'receipt_number' => sprintf('REC-2026-%06d', $n + 5000 + random_int(0, 99999)),
            'payment_id' => $payment->id, 'amount' => $paid ?? $charge->amount, 'method' => $method,
            'reference' => $method === 'transferencia' ? "TR-$n" : null, 'date' => $date,
        ]);
    }

    return $payment;
}

/**
 * Conjunto conocido. Cobros: A = 100, B = 50.
 *  p1 m1/A realizado efectivo      2026-03-10  paga 100
 *  p2 m2/A realizado transferencia 2026-03-12  paga 100
 *  p3 m1/B pendiente               2026-03-15  paga 0
 *  p4 m3/B realizado efectivo      2026-04-02  paga 50
 *  p5 m2/B pendiente               2026-04-05  movimiento de 20 (saldo 30)
 * Cobrado 350 · pagado 270 · saldo 80 · efectivo 170 (3) · transferencia 100 (1).
 */
function rpDataset(): array
{
    $m1 = rpMember('1000001', 'Ñandú', 'Peña', 'Lara', 'activo', 2);
    $m2 = rpMember('1000002', 'Rosa', 'Quispe', 'Mamani', 'activo', 1);
    $m3 = rpMember('1000003', 'Pedro', 'Rojas', 'Soto', 'inactivo', 0);
    $m4 = rpMember('1000004', 'Ana', 'Vega', 'Cruz', 'suspendido', 0);

    $a = Charge::create(['name' => 'Cuota A', 'description' => 'Cuota A', 'amount' => 100]);
    $b = Charge::create(['name' => 'Cuota B', 'description' => 'Cuota B', 'amount' => 50]);

    $p1 = rpPayment($m1, $a, '2026-03-10', 'realizado', 'efectivo');
    $p2 = rpPayment($m2, $a, '2026-03-12', 'realizado', 'transferencia');
    $p3 = rpPayment($m1, $b, '2026-03-15', 'pendiente');
    $p4 = rpPayment($m3, $b, '2026-04-02', 'realizado', 'efectivo');
    $p5 = rpPayment($m2, $b, '2026-04-05', 'pendiente', 'efectivo', 20.0);

    return compact('m1', 'm2', 'm3', 'm4', 'a', 'b', 'p1', 'p2', 'p3', 'p4', 'p5');
}
