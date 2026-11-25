<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * FUENTE ÚNICA de la lógica de saldos de los pagos:
 *   pagado = suma de payment_transactions.amount
 *   saldo  = monto - pagado (nunca negativo)
 * La usan Payment (accessors), AccountStatement, los informes y el dashboard.
 * Hay dos representaciones de la MISMA fórmula: PHP (una fila) y SQL (totales en la base de datos).
 */
class PaymentBalances
{
    /** Subconsulta SQL correlacionada con `payments`: lo pagado. */
    public const PAID_SQL = '(SELECT COALESCE(SUM(pt.amount), 0) FROM payment_transactions pt WHERE pt.payment_id = payments.id)';

    /** Expresión SQL portable (SQLite y PostgreSQL) del saldo de un pago. */
    public static function balanceSql(): string
    {
        $diff = '(payments.amount - '.self::PAID_SQL.')';

        return "CASE WHEN $diff > 0 THEN $diff ELSE 0 END";
    }

    /** Saldo de una fila en PHP (misma fórmula que balanceSql). */
    public static function balance(float|string $amount, float|string $paid): float
    {
        return round(max(0, (float) $amount - (float) $paid), 2);
    }

    /** Agrega `paid_amount` (suma de movimientos) a una consulta de pagos. */
    public static function withPaid(Builder|Relation $query): Builder|Relation
    {
        return $query->withSum('transactions as paid_amount', 'amount');
    }

    /**
     * Totales en la base de datos sobre una consulta de pagos (ya filtrada).
     *
     * @return array{count: int, charged: float, paid: float, balance: float}
     */
    public static function totals(Builder $filtered): array
    {
        $row = $filtered->clone()->reorder()->toBase()
            ->selectRaw('COUNT(*) AS c, COALESCE(SUM(payments.amount), 0) AS charged, COALESCE(SUM('.self::PAID_SQL.'), 0) AS paid, COALESCE(SUM('.self::balanceSql().'), 0) AS balance')
            ->first();

        return [
            'count' => (int) $row->c,
            'charged' => round((float) $row->charged, 2),
            'paid' => round((float) $row->paid, 2),
            'balance' => round((float) $row->balance, 2),
        ];
    }
}
