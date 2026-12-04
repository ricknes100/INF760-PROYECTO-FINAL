<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Route extends Model
{
    protected $fillable = [
        'line_id',
        'distance_km',
        'path',
        'available',
    ];

    protected $casts = [
        'available'   => 'boolean',
        'distance_km' => 'decimal:2',
        'path'        => 'array',
    ];

    public function line(): BelongsTo
    {
        return $this->belongsTo(Line::class, 'line_id');
    }

    /** Tramos de los que salió el trazo (`order` = nº de tramo entre paradas, desde 1). */
    public function segments(): BelongsToMany
    {
        return $this->belongsToMany(Segment::class, 'route_segment')
            ->withPivot('order', 'reversed')
            ->orderBy('route_segment.order');
    }

    public function stops(): BelongsToMany
    {
        return $this->belongsToMany(Stop::class, 'route_stop', 'route_id', 'stop_id')
                    ->withPivot('stop_type', 'stop_order', 'on_sign');
    }
}
