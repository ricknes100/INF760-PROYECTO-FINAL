<?php

use App\Support\ReceiptNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('UT-ReceiptNumber: el primero es REC-AAAA-000001 (la migración siembra el contador en 0)', function () {
    expect(DB::table('receipt_counters')->value('last_number'))->toBe(0);

    expect(ReceiptNumber::next('2026-03-10'))->toBe('REC-2026-000001')
        ->and(DB::table('receipt_counters')->value('last_number'))->toBe(1);
});

test('UT-ReceiptNumber: si falta la fila del contador se crea', function () {
    DB::table('receipt_counters')->delete();

    expect(ReceiptNumber::next('2026-03-10'))->toBe('REC-2026-000001')
        ->and(DB::table('receipt_counters')->count())->toBe(1);
});

test('UT-ReceiptNumber: es correlativo y el correlativo continúa entre años', function () {
    expect(ReceiptNumber::next('2026-12-31'))->toBe('REC-2026-000001')
        ->and(ReceiptNumber::next(Carbon::parse('2027-01-01')))->toBe('REC-2027-000002')
        ->and(ReceiptNumber::next('2027-06-01'))->toBe('REC-2027-000003');
});

test('UT-ReceiptNumber: continúa desde un contador existente y desborda el relleno sin cortar', function () {
    DB::table('receipt_counters')->where('id', 1)->update(['last_number' => 41]);
    expect(ReceiptNumber::next('2026-01-01'))->toBe('REC-2026-000042');

    DB::table('receipt_counters')->where('id', 1)->update(['last_number' => 999999]);
    expect(ReceiptNumber::next('2026-01-01'))->toBe('REC-2026-1000000');
});

test('UT-ReceiptNumber: fuera de una transacción lanza LogicException', function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();   // RefreshDatabase envuelve cada prueba en una transacción
    }

    try {
        expect(fn () => ReceiptNumber::next('2026-01-01'))->toThrow(LogicException::class, 'dentro de una transacción');
    } finally {
        DB::beginTransaction();
    }
});

test('UT-ReceiptNumber: si la transacción se revierte, el contador no avanza (sin saltos)', function () {
    try {
        DB::transaction(function () {
            ReceiptNumber::next('2026-01-01');
            throw new RuntimeException('falla después de numerar');
        });
    } catch (RuntimeException) {
    }

    expect(ReceiptNumber::next('2026-01-01'))->toBe('REC-2026-000001');
});
