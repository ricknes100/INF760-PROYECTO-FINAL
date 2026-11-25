<?php

namespace App\Http\Requests;

use App\Models\Line;
use Illuminate\Validation\Rule;

class UpdateLineRequest extends StoreLineRequest
{
    /**
     * En la edición cada sentido es opcional: si se envía, se envía completo (trazo y paradas).
     * El nombre puede repetirse solo con las filas de la misma línea (ida y vuelta).
     */
    public function rules(): array
    {
        return array_merge([
            'name'   => ['required', 'string', 'max:255', $this->uniqueName()],
            'color'  => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{3,6}$/'],
            'active' => ['sometimes', 'boolean'],
        ], $this->directionRules('ida', 'sometimes'), $this->directionRules('vuelta', 'sometimes'));
    }

    protected function uniqueName()
    {
        /** @var Line $line */
        $line = $this->route('line');

        return Rule::unique('lines', 'name')->where(fn ($q) => $q->where('name', '!=', $line->name));
    }
}
