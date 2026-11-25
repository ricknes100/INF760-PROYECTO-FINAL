<?php

namespace App\Http\Requests;

use App\Support\MinuteFiles;

class UpdateMinuteRequest extends StoreMinuteRequest
{
    /** En la edición el archivo es opcional: si se sube uno nuevo reemplaza al anterior. */
    public function rules(): array
    {
        return ['file' => MinuteFiles::rules(required: false)] + parent::rules();
    }
}
