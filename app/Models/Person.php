<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Person extends Model
{
    protected $primaryKey = 'ci';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'ci', 
        'name',
        'first_surname',
        'second_surname',
        'phone',
        'photo'
    ];

    public function member(): HasOne
    {
        return $this->hasOne(Member::class);
    }

    protected $appends = ['full_name'];
    public function getFullNameAttribute(): string
    {
        return "{$this->first_surname} {$this->second_surname} {$this->name}";
    }
}
