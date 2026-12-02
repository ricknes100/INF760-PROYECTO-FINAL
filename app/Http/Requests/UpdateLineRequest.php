<?php

namespace App\Http\Requests;

class UpdateLineRequest extends StoreLineRequest
{
    /**
     * En la edición cada sentido es opcional: si se envía, se envía completo (trazo y paradas).
     * Los identificadores solo pueden coincidir con las filas de la misma línea.
     */
    public function rules(): array
    {
        return array_merge(
            $this->commonRules(),
            $this->directionRules('ida', 'sometimes'),
            $this->directionRules('vuelta', 'sometimes'),
            $this->identifierRules(),
        );
    }
}
