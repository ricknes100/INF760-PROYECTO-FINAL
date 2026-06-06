<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Member extends Model
{
     protected $fillable = [
        'person_ci',
        'user_id',
        'license_id',
        'birth_date',
        'affiliation_date',
        'status',
    ];

    protected $casts = [
        'birth_date'        => 'date',
        'affiliation_date'  => 'date',
    ];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_ci', 'ci');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class, 'license_id', 'license_number');
    }
}
