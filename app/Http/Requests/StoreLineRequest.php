<?php

namespace App\Http\Requests;

use App\Models\Line;
use Illuminate\Foundation\Http\FormRequest;
use App\Support\Fold;

/**
 * Una línea se crea con sus dos sentidos a la vez:
 *   { name, color, active, ida: { path: [{lat,lng}...], stops: [{id, inBanner}...] }, vuelta: { ... } }
 */
class StoreLineRequest extends FormRequest
{
    public const MAX_PATH_POINTS = 500;
    public const SIGN_STOPS = 5;

    /** El acceso ya está protegido por el middleware de permisos de la ruta. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Nombre sin espacios sobrantes.
        if ($this->has('name')) {
            $this->merge(['name' => Fold::name($this->input('name'))]);
        }

        // El color se guarda sin '#', como lo espera el listado.
        if (is_string($this->color)) {
            $this->merge(['color' => ltrim($this->color, '#')]);
        }
    }

    public function rules(): array
    {
        return array_merge([
            'name'   => $this->nameRules(),
            'color'  => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{3,6}$/'],
            'active' => ['sometimes', 'boolean'],
        ], $this->directionRules('ida', 'required'), $this->directionRules('vuelta', 'required'));
    }

    /**
     * Nombre único por línea, sin distinguir mayúsculas, tildes ni espacios sobrantes.
     * Al editar se ignoran las dos filas de la propia línea (ida y vuelta).
     */
    protected function nameRules(?Line $line = null): array
    {
        return ['required', 'string', 'max:255', function ($attribute, $value, $fail) use ($line) {
            $taken = Line::query()
                ->when($line, fn ($q) => $q
                    ->whereNotIn('id', array_filter([$line->id, $line->pair_id]))
                    ->where('name', '!=', $line->name))
                ->whereRaw(Fold::sql('TRIM(name)').' = ?', [Fold::text((string) Fold::name($value))])
                ->exists();

            if ($taken) {
                $fail('Ya existe una línea con ese nombre.');
            }
        }];
    }

    protected function directionRules(string $dir, string $presence): array
    {
        return [
            $dir                          => [$presence, 'array'],
            "$dir.path"                   => ['required_with:'.$dir, 'array', 'min:2', 'max:'.self::MAX_PATH_POINTS],
            "$dir.path.*.lat"             => ['required', 'numeric', 'between:-90,90'],
            "$dir.path.*.lng"             => ['required', 'numeric', 'between:-180,180'],
            "$dir.stops"                  => ['required_with:'.$dir, 'array', 'min:2'],
            "$dir.stops.*.id"             => ['required', 'integer', 'distinct', 'exists:stops,id'],
            "$dir.stops.*.inBanner"       => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            foreach (Line::DIRECTIONS as $dir) {
                $stops = $this->input("$dir.stops");
                if (! is_array($stops) || count($stops) < 2) {
                    continue;
                }

                $total = count($stops);
                $expected = min(self::SIGN_STOPS, $total);
                $marked = collect($stops)
                    ->filter(fn ($s) => is_array($s) && filter_var($s['inBanner'] ?? false, FILTER_VALIDATE_BOOLEAN))
                    ->count();

                if ($marked !== $expected) {
                    $label = $dir === 'ida' ? 'la ida' : 'la vuelta';
                    $validator->errors()->add("$dir.stops", $total >= self::SIGN_STOPS
                        ? "El cartel de $label debe tener exactamente ".self::SIGN_STOPS." paradas (seleccionaste $marked)."
                        : "El cartel de $label debe incluir todas sus paradas ($total) porque son menos de ".self::SIGN_STOPS.'.');
                }
            }
        }];
    }

    public function messages(): array
    {
        $messages = [
            'name.required'  => 'El identificador es obligatorio.',
            'name.unique'    => 'Ya existe una línea con ese nombre.',
            'color.regex'    => 'El color no es válido.',
        ];

        foreach (['ida' => 'la ida', 'vuelta' => 'la vuelta'] as $dir => $label) {
            $messages += [
                "$dir.required"            => "Completa los datos de $label.",
                "$dir.path.required_with"  => "Dibuja el trazo de $label en el mapa.",
                "$dir.path.min"            => "El trazo de $label necesita al menos 2 puntos.",
                "$dir.path.max"            => "El trazo de $label no puede tener más de ".self::MAX_PATH_POINTS.' puntos.',
                "$dir.path.*.lat.between"  => "La latitud de un punto de $label debe estar entre -90 y 90.",
                "$dir.path.*.lng.between"  => "La longitud de un punto de $label debe estar entre -180 y 180.",
                "$dir.path.*.lat.required" => "Falta la latitud de un punto de $label.",
                "$dir.path.*.lng.required" => "Falta la longitud de un punto de $label.",
                "$dir.path.*.lat.numeric"  => "La latitud de un punto de $label no es válida.",
                "$dir.path.*.lng.numeric"  => "La longitud de un punto de $label no es válida.",
                "$dir.stops.required_with" => "Selecciona las paradas de $label.",
                "$dir.stops.min"           => "$label necesita al menos origen y destino.",
                "$dir.stops.*.id.exists"   => "Una de las paradas de $label no existe.",
                "$dir.stops.*.id.distinct" => "No repitas paradas en $label.",
            ];
        }

        return $messages;
    }
}
