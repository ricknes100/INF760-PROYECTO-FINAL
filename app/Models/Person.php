<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Person extends Model
{
    protected $primaryKey = 'ci';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['ci', 'nombre', 'ap_paterno', 'ap_materno', 'telefono', 'foto'];
}
