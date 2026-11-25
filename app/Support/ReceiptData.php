<?php

namespace App\Support;

use App\Models\PaymentTransaction;

/** Datos que muestra el recibo (los usa la vista PDF y las pruebas). */
class ReceiptData
{
    public static function for(PaymentTransaction $t): array
    {
        $t->loadMissing('payment.charge', 'payment.member.person', 'registeredBy');
        $payment = $t->payment;

        // Saldo del cobro después de este movimiento.
        $paidUntilNow = (float) $payment->transactions()->where('id', '<=', $t->id)->sum('amount');
        $balanceAfter = max(0, round((float) $payment->amount - $paidUntilNow, 2));

        return [
            'union' => config('sindicato.name'),
            'city' => config('sindicato.city'),
            'number' => $t->receipt_number,
            'date' => $t->date->format('d/m/Y'),
            'member_name' => $payment->member?->person?->full_name,
            'member_ci' => $payment->member?->person_id,
            'concept' => $payment->charge?->name,
            'description' => $payment->charge?->description,
            'amount' => number_format((float) $t->amount, 2, '.', ''),
            'amount_words' => AmountInWords::bolivianos($t->amount),
            'method' => $t->method === 'transferencia' ? 'Transferencia' : 'Efectivo',
            'reference' => $t->method === 'transferencia' ? $t->reference : null,
            'observation' => $t->observation,
            'balance_after' => number_format($balanceAfter, 2, '.', ''),
            'registered_by' => $t->registeredBy?->name,
        ];
    }
}
