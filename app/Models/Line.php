<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Line extends Model
{
    protected $fillable = [
        'name',
        'direction',
        'color',
        'active'
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    public const DIRECTIONS = ['ida', 'vuelta'];

    /** La otra fila de la pareja (ida <-> vuelta), unidas por el nombre. */
    public function partner(): ?self
    {
        return static::where('name', $this->name)
            ->where('direction', $this->direction === 'ida' ? 'vuelta' : 'ida')
            ->first();
    }

    public function route(): HasOne
    {
        return $this->hasOne(Route::class, 'line_id');
    }
}
