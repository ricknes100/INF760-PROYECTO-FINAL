<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Punto de paso intermedio de un tramo (los extremos son las paradas). */
class Waypoint extends Model
{
    protected $fillable = ['segment_id', 'position', 'latitude', 'longitude'];

    protected $casts = ['position' => 'integer', 'latitude' => 'float', 'longitude' => 'float'];

    public function segment(): BelongsTo
    {
        return $this->belongsTo(Segment::class);
    }
}
