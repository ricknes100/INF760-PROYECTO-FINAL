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

    public function route(): HasOne
    {
        return $this->hasOne(Route::class, 'line_id');
    }
}
