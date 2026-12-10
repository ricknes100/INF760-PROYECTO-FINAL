<?php

namespace App\Http\Requests;

use App\Models\Segment;
use App\Support\Fold;
use App\Support\StopRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreSegmentRequest extends FormRequest
{
    public const NAME_MAX = 60;
    public const MAX_WAYPOINTS = StoreLineRequest::MAX_PATH_POINTS - 2;

    /** El acceso ya está protegido por el middleware de permisos de la ruta. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => Fold::name($this->input('name'))]);
    }

    public function rules(): array
    {
        $unique = function ($attribute, $value, $fail) {
            $taken = Segment::query()
                ->when($this->route('segment'), fn ($q, $segment) => $q->whereKeyNot($segment->id))
                ->whereRaw(Fold::sql('TRIM(name)').' = ?', [Fold::text((string) $value)])
                ->exists();

            if ($taken) {
                $fail('Ya existe un tramo con ese nombre.');
            }
        };

        return [
            'name'                => ['bail', 'required', 'string', 'max:'.self::NAME_MAX, $unique],
            'origin_stop_id'      => ['required', 'integer', 'exists:stops,id'],
            'destination_stop_id' => ['required', 'integer', 'exists:stops,id', 'different:origin_stop_id'],
            'waypoints'           => ['required', 'array', 'min:'.Segment::MIN_WAYPOINTS, 'max:'.self::MAX_WAYPOINTS],
            'waypoints.*.lat'     => ['required', 'numeric', 'between:'.StopRules::LAT_MIN.','.StopRules::LAT_MAX],
            'waypoints.*.lng'     => ['required', 'numeric', 'between:'.StopRules::LNG_MIN.','.StopRules::LNG_MAX],
            'available'           => ['required', 'boolean'],
            'is_default'          => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($this->boolean('is_default') && ! $this->boolean('available')) {
                $validator->errors()->add('is_default', 'Un tramo predeterminado debe estar disponible.');
            }
        }];
    }

    public function messages(): array
    {
        $waypoints = 'Un tramo necesita al menos '.Segment::MIN_WAYPOINTS.' puntos de paso entre las paradas. Dibuja la ruta en el mapa.';
        $outside = 'Los puntos del trazo deben estar dentro de Bolivia.';

        return [
            'name.required'                 => 'Escribe el nombre del tramo.',
            'name.max'                      => 'El nombre no puede tener más de '.self::NAME_MAX.' caracteres.',
            'origin_stop_id.required'       => 'Elige la parada de origen.',
            'destination_stop_id.required'  => 'Elige la parada de destino.',
            'origin_stop_id.exists'         => 'La parada de origen no existe.',
            'destination_stop_id.exists'    => 'La parada de destino no existe.',
            'destination_stop_id.different' => 'El origen y el destino deben ser distintos.',
            'waypoints.required'            => $waypoints,
            'waypoints.min'                 => $waypoints,
            'waypoints.max'                 => 'El trazo no puede tener más de '.self::MAX_WAYPOINTS.' puntos de paso.',
            'waypoints.*.lat.between'       => $outside,
            'waypoints.*.lng.between'       => $outside,
            'waypoints.*.lat.required'      => 'Falta la latitud de un punto de paso.',
            'waypoints.*.lng.required'      => 'Falta la longitud de un punto de paso.',
            'waypoints.*.lat.numeric'       => 'La latitud de un punto de paso no es válida.',
            'waypoints.*.lng.numeric'       => 'La longitud de un punto de paso no es válida.',
        ];
    }
}
