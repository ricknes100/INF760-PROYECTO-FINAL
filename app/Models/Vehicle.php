<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vehicle extends Model
{
    protected $primaryKey = 'plate';
    public $incrementing = false;
    protected $keyType = 'string';
    
    protected $fillable = [
        'member_id',
        'plate',
        'brand',
        'model',
        'ruat',
        'available',
    ];

    protected $casts = [
        'available' => 'boolean',
    ];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
