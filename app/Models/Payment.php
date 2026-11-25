<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $fillable = [
        'member_id',
        'charge_id',
        'amount',
        'payment_method',
        'date',
        'observation',
        'status',
    ];

    protected $appends = ['paid_amount', 'balance'];

    protected $casts = [
        'date'   => 'date',
        'amount' => 'decimal:2',
    ];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    /** Suma de movimientos (usa `paid_amount` si se cargó con loadSum/withSum). */
    protected function paidAmount(): Attribute
    {
        return Attribute::get(fn ($value) => number_format(
            (float) ($value ?? $this->transactions()->sum('amount')), 2, '.', ''
        ));
    }

    /** Saldo por cobrar: monto menos lo pagado (no hay pagos parciales: 0 o el monto completo). */
    protected function balance(): Attribute
    {
        return Attribute::get(fn () => number_format(
            \App\Support\PaymentBalances::balance($this->amount, $this->paid_amount), 2, '.', ''
        ));
    }
}
