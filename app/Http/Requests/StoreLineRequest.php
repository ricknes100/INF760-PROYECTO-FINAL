<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLineRequest extends FormRequest
{
    /** El acceso ya está protegido por el middleware de permisos de la ruta. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // El color se guarda sin '#', como lo espera el listado.
        if (is_string($this->color)) {
            $this->merge(['color' => ltrim($this->color, '#')]);
        }
    }

    public function rules(): array
    {
        return [
            'name'                 => ['required', 'string', 'max:255'],
            'direction'            => ['required', Rule::in(['ida', 'vuelta'])],
            'color'                => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{3,6}$/'],
            'active'               => ['sometimes', 'boolean'],
            'route'                => ['required', 'array', 'min:2'],
            'route.*.lat'          => ['required', 'numeric', 'between:-90,90'],
            'route.*.lng'          => ['required', 'numeric', 'between:-180,180'],
            'selectedStops'        => ['required', 'array', 'min:2'],
            'selectedStops.*.id'   => ['required', 'integer', 'distinct', 'exists:stops,id'],
            'selectedStops.*.inBanner' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            $inBanner = collect($this->input('selectedStops', []))
                ->filter(fn ($s) => filter_var($s['inBanner'] ?? false, FILTER_VALIDATE_BOOLEAN))
                ->count();

            if ($inBanner > 5) {
                $validator->errors()->add('selectedStops', 'No puedes seleccionar más de 5 paradas para el cartel.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'name.required'          => 'El identificador es obligatorio.',
            'direction.in'           => 'La dirección debe ser ida o vuelta.',
            'color.regex'            => 'El color no es válido.',
            'route.required'         => 'Dibuja la ruta en el mapa.',
            'route.min'              => 'Dibuja al menos 2 puntos en el mapa para trazar la ruta.',
            'selectedStops.required' => 'Selecciona las paradas de la línea.',
            'selectedStops.min'      => 'La línea necesita al menos origen y destino.',
            'selectedStops.*.id.exists'   => 'Una de las paradas no existe.',
            'selectedStops.*.id.distinct' => 'No repitas paradas en la línea.',
        ];
    }
}
