<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tramo: camino registrado de la parada de origen a la de destino. */
class Segment extends Model
{
    /** Puntos de paso (que NO son paradas) que necesita un tramo para guardarse. */
    public const MIN_WAYPOINTS = 3;

    protected $fillable = ['name', 'origin_stop_id', 'destination_stop_id', 'distance_km', 'is_default', 'available'];

    protected $casts = [
        'origin_stop_id'      => 'integer',
        'destination_stop_id' => 'integer',
        'distance_km'         => 'decimal:2',
        'is_default'          => 'boolean',
        'available'           => 'boolean',
    ];

    public function originStop(): BelongsTo
    {
        return $this->belongsTo(Stop::class, 'origin_stop_id');
    }

    public function destinationStop(): BelongsTo
    {
        return $this->belongsTo(Stop::class, 'destination_stop_id');
    }

    public function waypoints(): HasMany
    {
        return $this->hasMany(Waypoint::class)->orderBy('position');
    }

    public function routes(): BelongsToMany
    {
        return $this->belongsToMany(Route::class, 'route_segment')->withPivot('order', 'reversed');
    }

    /** [A, ...puntos de paso, B] con las coordenadas ACTUALES de las paradas. */
    public function polyline(bool $reversed = false): array
    {
        $point = fn ($model) => ['lat' => (float) $model->latitude, 'lng' => (float) $model->longitude];

        $points = [
            $point($this->originStop),
            ...$this->waypoints->map($point)->all(),
            $point($this->destinationStop),
        ];

        return $reversed ? array_reverse($points) : $points;
    }
}
