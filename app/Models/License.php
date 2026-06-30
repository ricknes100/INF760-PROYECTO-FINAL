<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class License extends Model
{
    protected $primaryKey = 'license_number';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'license_number',
        'expiration_date'
    ];

    protected $casts = [
        'expiration_date' => 'date:d/m/Y',
    ];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'license_number', 'license_id');
    }

}
