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

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'license_number', 'license_id');
    }

}
