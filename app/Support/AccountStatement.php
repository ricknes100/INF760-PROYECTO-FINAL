<?php

namespace App\Support;

use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentTransaction;

/** Estado de cuenta de un afiliado: cobros, recibos emitidos y totales (desde los movimientos reales). */
class AccountStatement
{
    /** @return array{member: array, items: array, receipts: array, totals: array} */
    public static function for(Member $member): array
    {
        $member->loadMissing('person');

        $payments = $member->payments()
            ->with('charge:id,name,description')
            ->withSum('transactions as paid_amount', 'amount')
            ->orderBy('id')
            ->get();

        $items = $payments->map(fn (Payment $p) => [
            'id' => $p->id,
            'concept' => $p->charge?->name,
            'description' => $p->charge?->description,
            'amount' => (float) $p->amount,
            'paid' => (float) $p->paid_amount,
            'balance' => (float) $p->balance,
            'status' => $p->status,
        ])->all();

        $receipts = PaymentTransaction::query()
            ->whereIn('payment_id', $payments->pluck('id'))
            ->with('payment.charge:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn (PaymentTransaction $t) => [
                'id' => $t->id,
                'receipt_number' => $t->receipt_number,
                'date' => $t->date->toDateString(),
                'concept' => $t->payment->charge?->name,
                'amount' => (float) $t->amount,
                'method' => $t->method,
                'reference' => $t->reference,
            ])->all();

        return [
            'member' => [
                'name' => $member->person?->full_name,
                'ci' => $member->person_id,
                'license' => $member->license_id,
            ],
            'items' => $items,
            'receipts' => $receipts,
            'totals' => [
                'charged' => round(array_sum(array_column($items, 'amount')), 2),
                'paid' => round(array_sum(array_column($items, 'paid')), 2),
                'balance' => round(array_sum(array_column($items, 'balance')), 2),
            ],
        ];
    }
}
