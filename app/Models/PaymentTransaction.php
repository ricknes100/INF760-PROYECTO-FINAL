<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Movimiento (cobro efectivo o por transferencia) que cancela un Payment. */
class PaymentTransaction extends Model
{
    public const METHODS = ['efectivo', 'transferencia'];

    protected $fillable = [
        'receipt_number', 'payment_id', 'amount', 'method', 'reference', 'date', 'observation', 'registered_by',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    /** Los movimientos son registros contables: no se eliminan ni se altera su monto o recibo. */
    protected static function booted(): void
    {
        static::updating(function (self $t) {
            if ($t->isDirty(['amount', 'receipt_number', 'payment_id'])) {
                throw new \LogicException('No se puede modificar el monto ni el número de recibo de un movimiento.');
            }
        });

        static::deleting(function () {
            throw new \LogicException('Los movimientos de pago no se pueden eliminar.');
        });
    }

    /** members.view no aplica: payments.view (secretario y admin), o el movimiento es del propio afiliado. */
    public function receiptViewableBy(User $user): bool
    {
        return $user->can('payments.view')
            || $this->payment->member?->user_id === $user->id;
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }
}
