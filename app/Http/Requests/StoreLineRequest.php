<?php

namespace App\Http\Requests;

use App\Models\Line;
use App\Models\Segment;
use App\Models\Stop;
use App\Support\RouteCoverage;
use Illuminate\Foundation\Http\FormRequest;
use App\Support\LineIdentifier;

/**
 * Una línea se crea con sus dos sentidos a la vez:
 *   { mode: same|different, name (same), color, active,
 *     ida: { name (different), path: [{lat,lng}...], stops: [{id, inBanner}...] }, vuelta: { ... } }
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
        $this->merge(['mode' => $this->input('mode') ?? 'same']);

        // Identificadores recortados y en mayúsculas.
        if ($this->has('name')) {
            $this->merge(['name' => LineIdentifier::normalize($this->input('name'))]);
        }
        foreach (Line::DIRECTIONS as $dir) {
            $data = $this->input($dir);
            if (is_array($data) && isset($data['name'])) {
                $this->merge([$dir => ['name' => LineIdentifier::normalize($data['name'])] + $data]);
            }
        }

        // El color se guarda sin '#', como lo espera el listado.
        if (is_string($this->color)) {
            $this->merge(['color' => ltrim($this->color, '#')]);
        }
    }

    public function rules(): array
    {
        return array_merge(
            $this->commonRules(),
            $this->directionRules('ida', 'required'),
            $this->directionRules('vuelta', 'required'),
            $this->identifierRules(),
        );
    }

    protected function commonRules(): array
    {
        return [
            'mode'   => ['required', 'in:same,different'],
            'color'  => ['nullable', 'string', 'regex:/^[0-9a-fA-F]{3,6}$/'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /** Campos de identificador según el modo. */
    protected function identifierFields(): array
    {
        return $this->input('mode') === 'different' ? ['ida.name', 'vuelta.name'] : ['name'];
    }

    protected function identifierRules(): array
    {
        $format = function ($attribute, $value, $fail) {
            if ($error = LineIdentifier::formatError((string) $value)) {
                $fail($error);
            }
        };

        return array_fill_keys($this->identifierFields(), ['bail', 'required', 'string', $format]);
    }

    /** @return array{ida: ?string, vuelta: ?string} identificador de cada sentido */
    public function identifiers(): array
    {
        $different = $this->input('mode') === 'different';

        return [
            'ida'    => $this->input($different ? 'ida.name' : 'name'),
            'vuelta' => $this->input($different ? 'vuelta.name' : 'name'),
        ];
    }

    /** Filas de la línea que se edita (ninguna al crear). */
    public function ownIds(): array
    {
        $line = $this->route('line');

        return $line ? array_values(array_filter([$line->id, $line->pair_id])) : [];
    }

    /** Regla 1:1: campo => mensaje para los identificadores que ya son de otra línea. */
    public function takenErrors(): array
    {
        $values = [];
        foreach ($this->identifierFields() as $field) {
            $values[$field] = (string) $this->input($field);
        }

        return LineIdentifier::takenErrors($values, $this->ownIds());
    }

    protected function directionRules(string $dir, string $presence): array
    {
        // Al editar, un sentido puede traer solo su identificador (sin tocar trazo ni paradas).
        $with = $presence === 'required' ? "required_with:$dir" : "required_with:$dir.path,$dir.stops";

        return [
            $dir                          => [$presence, 'array'],
            "$dir.path"                   => [$with, 'array', 'min:2', 'max:'.self::MAX_PATH_POINTS],
            "$dir.path.*.lat"             => ['required', 'numeric', 'between:-90,90'],
            "$dir.path.*.lng"             => ['required', 'numeric', 'between:-180,180'],
            "$dir.stops"                  => [$with, 'array', 'min:2'],
            "$dir.stops.*.id"             => ['required', 'integer', 'distinct', 'exists:stops,id'],
            "$dir.stops.*.inBanner"       => ['sometimes', 'boolean'],
            // Tramos registrados de los que salió el trazo (opcional).
            "$dir.segments"               => ['sometimes', 'array'],
            "$dir.segments.*.order"       => ['required', 'integer', 'min:1', 'distinct'],
            "$dir.segments.*.segment_id"  => ['required', 'integer', 'exists:segments,id'],
            "$dir.segments.*.reversed"    => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            $ids = $this->identifiers();
            $clean = collect($this->identifierFields())->every(fn ($f) => ! $validator->errors()->has($f));

            if ($clean && $this->input('mode') === 'different'
                && LineIdentifier::key($ids['ida']) === LineIdentifier::key($ids['vuelta'])) {
                $validator->errors()->add('vuelta.name', 'La ida y la vuelta deben tener identificadores distintos.');
            } elseif ($clean) {
                foreach ($this->takenErrors() as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            }

            // Antes que el cartel: este también escribe en "$dir.stops" y no es un error de formato.
            $this->checkCoverage($validator);
            $this->checkSegments($validator);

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

    /** El trazo de cada sentido enviado debe pasar por todas sus paradas, en orden. */
    private function checkCoverage($validator): void
    {
        $keys = $validator->errors()->keys();
        $broken = fn (string $field) => collect($keys)->contains(fn ($k) => $k === $field || str_starts_with($k, "$field."));

        $directions = collect(Line::DIRECTIONS)->filter(fn ($dir) => is_array($this->input("$dir.path"))
            && is_array($this->input("$dir.stops"))
            && ! $broken("$dir.path") && ! $broken("$dir.stops"));

        if ($directions->isEmpty()) {
            return;
        }

        $found = Stop::whereIn('id', $directions->flatMap(fn ($dir) => array_column($this->input("$dir.stops"), 'id')))
            ->get(['id', 'name', 'latitude', 'longitude'])
            ->keyBy('id');

        foreach ($directions as $dir) {
            $stops = collect($this->input("$dir.stops"))->map(fn ($s) => $found[(int) $s['id']]->toArray())->all();
            $problems = RouteCoverage::check($this->input("$dir.path"), $stops);

            if ($problems === []) {
                continue;
            }

            $label = $dir === 'ida' ? 'la ida' : 'la vuelta';
            $messages = array_map(fn ($p) => $p['kind'] === 'orden'
                ? "El trazo de $label pasa por «{$p['name']}» fuera de orden: debe recorrer las paradas en el orden indicado."
                : "El trazo de $label no pasa por la parada «{$p['name']}» (queda a {$p['distance_m']} m del trazo; máximo ".RouteCoverage::TOLERANCE_M.' m).',
                array_slice($problems, 0, 3));

            if (count($problems) > 3) {
                $messages[] = '… y '.(count($problems) - 3).' más.';
            }

            // Un solo mensaje de varias líneas: Inertia solo envía el primero de cada clave.
            $validator->errors()->add("$dir.path", implode("\n", $messages));
        }
    }

    /**
     * Las líneas solo se trazan con tramos registrados: cada par de paradas consecutivas necesita un
     * vínculo, y cada vínculo debe ir entre SUS dos paradas (no se compara el trazo).
     */
    private function checkSegments($validator): void
    {
        foreach (Line::DIRECTIONS as $dir) {
            $stops = $this->input("$dir.stops");
            $links = $this->input("$dir.segments") ?? [];
            $broken = collect($validator->errors()->keys())
                ->contains(fn ($k) => str_starts_with($k, "$dir.segments") || str_starts_with($k, "$dir.stops"));

            // Editar solo nombre, color o estado no envía trazo ni paradas.
            if (! is_array($this->input("$dir.path")) || ! is_array($stops) || ! is_array($links) || $broken) {
                continue;
            }

            $ids = array_map(fn ($s) => (int) $s['id'], array_values($stops));
            $segments = Segment::findMany(array_column($links, 'segment_id'))->keyBy('id');
            $label = $dir === 'ida' ? 'la ida' : 'la vuelta';
            $covered = [];

            foreach ($links as $link) {
                $order = (int) $link['order'];
                $segment = $segments[(int) $link['segment_id']];
                $ends = [$segment->origin_stop_id, $segment->destination_stop_id];

                if (filter_var($link['reversed'], FILTER_VALIDATE_BOOLEAN)) {
                    $ends = array_reverse($ends);
                }

                if ($order >= count($ids) || $ends !== [$ids[$order - 1], $ids[$order]]) {
                    $validator->errors()->add("$dir.segments", "El tramo «{$segment->name}» no corresponde a las paradas del tramo $order de $label.");

                    continue 2;
                }

                $covered[$order] = true;
            }

            $missing = array_values(array_filter(range(1, max(1, count($ids) - 1)), fn ($order) => count($ids) > 1 && ! isset($covered[$order])));

            if ($missing === []) {
                continue;
            }

            $names = Stop::whereIn('id', $ids)->pluck('name', 'id');
            $messages = array_map(
                fn ($order) => "Falta elegir el tramo registrado entre «{$names[$ids[$order - 1]]}» y «{$names[$ids[$order]]}» en $label.",
                array_slice($missing, 0, 3)
            );

            if (count($missing) > 3) {
                $messages[] = '… y '.(count($missing) - 3).' más.';
            }

            // Un solo mensaje de varias líneas: Inertia solo envía el primero de cada clave.
            $validator->errors()->add("$dir.segments", implode("\n", $messages));
        }
    }

    public function messages(): array
    {
        $messages = [
            'mode.in'              => 'Elige si el identificador es el mismo o distinto en cada sentido.',
            'name.required'        => 'El identificador es obligatorio.',
            'ida.name.required'    => 'El identificador de la ida es obligatorio.',
            'vuelta.name.required' => 'El identificador de la vuelta es obligatorio.',
            'color.regex'    => 'El color no es válido.',
        ];

        foreach (['ida' => 'la ida', 'vuelta' => 'la vuelta'] as $dir => $label) {
            $messages += [
                "$dir.required"            => "Completa los datos de $label.",
                "$dir.path.required_with"  => "Arma el trazo de $label con tramos registrados.",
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
                "$dir.segments.*.segment_id.exists" => "Uno de los tramos usados en $label ya no existe.",
                "$dir.segments.*.order.distinct"    => "Hay tramos repetidos en la misma posición de $label.",
            ];
        }

        return $messages;
    }
}
