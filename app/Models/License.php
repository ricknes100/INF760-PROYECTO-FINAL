<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class License extends Model
{
    protected $primaryKey = 'license_number';
    public $incrementing = false;
    protected $keyType = 'string';
}
