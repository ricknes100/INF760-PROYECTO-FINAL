<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stop extends Model
{
    protected $fillable = [
        'name',
        'latitude',
        'longitude'
    ];

    protected $casts = [
        'latitude'  => 'decimal:7',
        'longitude' => 'decimal:7',
    ];

    public function segmentsFrom(): HasMany
    {
        return $this->hasMany(Segment::class, 'origin_stop_id');
    }

    public function segmentsTo(): HasMany
    {
        return $this->hasMany(Segment::class, 'destination_stop_id');
    }

    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(Route::class, 'route_stop')
            ->withPivot(['stop_type', 'stop_order', 'on_sign']);
    }
}
