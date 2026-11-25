<?php

namespace App\Http\Requests;

class UpdateLineRequest extends StoreLineRequest
{
    /**
     * En la edición el recorrido es opcional: si no se redibuja,
     * se conserva la distancia actual; las paradas se reordenan aparte.
     */
    public function rules(): array
    {
        $rules = parent::rules();

        $rules['route']         = ['sometimes', 'array', 'min:2'];
        $rules['selectedStops'] = ['sometimes', 'array', 'min:2'];

        return $rules;
    }
}
