<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Número de recibo correlativo REC-AAAA-000001. El correlativo continúa entre años.
 * Se genera con una fila de contador bloqueada, dentro de la MISMA transacción que
 * crea el movimiento: si algo falla, el contador también se revierte y no hay saltos.
 */
class ReceiptNumber
{
    public static function next(Carbon|string $date): string
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('El número de recibo debe generarse dentro de una transacción.');
        }

        $counter = DB::table('receipt_counters')->where('id', 1)->lockForUpdate()->first();

        if ($counter === null) {
            DB::table('receipt_counters')->insert(['id' => 1, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $counter = (object) ['last_number' => 0];
        }

        $number = $counter->last_number + 1;
        DB::table('receipt_counters')->where('id', 1)->update(['last_number' => $number, 'updated_at' => now()]);

        return sprintf('REC-%s-%06d', Carbon::parse($date)->format('Y'), $number);
    }
}
