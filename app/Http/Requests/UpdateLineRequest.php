<?php

namespace App\Http\Requests;

class UpdateLineRequest extends StoreLineRequest
{
    /**
     * En la edición cada sentido es opcional: si se envía, se envía completo (trazo y paradas).
     * El nombre puede coincidir solo con las filas de la misma línea (ida y vuelta).
     */
    public function rules(): array
    {
        return array_merge([
            'name'   => $this->nameRules($this->route('line')),
            'color'  => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{3,6}$/'],
            'active' => ['sometimes', 'boolean'],
        ], $this->directionRules('ida', 'sometimes'), $this->directionRules('vuelta', 'sometimes'));
    }
}
