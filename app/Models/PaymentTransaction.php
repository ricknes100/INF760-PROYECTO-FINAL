<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Movimiento (cobro efectivo o por transferencia) que cancela un Payment. */
class PaymentTransaction extends Model
{
    public const METHODS = ['efectivo', 'transferencia'];

    protected $fillable = [
        'payment_id', 'amount', 'method', 'reference', 'date', 'observation', 'registered_by',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }
}
