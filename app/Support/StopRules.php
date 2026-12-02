<?php

namespace App\Support;

use App\Models\Stop;

/** Reglas de validación de una parada (compartidas por crear y editar). */
class StopRules
{
    public const NAME_MAX = 60;

    /** Límites de Bolivia; ajústalos aquí si hiciera falta relajarlos. */
    public const LAT_MIN = -23;
    public const LAT_MAX = -9;
    public const LNG_MIN = -70;
    public const LNG_MAX = -57;

    /** Nombre normalizado: sin espacios sobrantes (también internos). */
    public static function normalizeName(mixed $name): mixed
    {
        return is_string($name) ? trim(preg_replace('/\s+/u', ' ', $name)) : $name;
    }

    public static function rules(?Stop $ignore = null): array
    {
        return [
            'name' => [
                'required', 'string', 'max:'.self::NAME_MAX,
                function ($attribute, $value, $fail) use ($ignore) {
                    $taken = Stop::query()
                        ->when($ignore, fn ($q) => $q->where('id', '!=', $ignore->id))
                        ->whereRaw(self::foldSql('TRIM(name)').' = ?', [self::fold(self::normalizeName((string) $value))])
                        ->exists();
                    if ($taken) {
                        $fail('Ya existe una parada con ese nombre.');
                    }
                },
            ],
            'latitude'  => ['required', 'numeric', 'between:'.self::LAT_MIN.','.self::LAT_MAX],
            'longitude' => ['required', 'numeric', 'between:'.self::LNG_MIN.','.self::LNG_MAX],
        ];
    }

    public static function messages(): array
    {
        $outside = 'La ubicación debe estar dentro de Bolivia.';

        return [
            'name.required'      => 'Escribe el nombre de la parada.',
            'name.max'           => 'El nombre no puede tener más de '.self::NAME_MAX.' caracteres.',
            'latitude.required'  => 'Elige la ubicación en el mapa.',
            'longitude.required' => 'Elige la ubicación en el mapa.',
            'latitude.numeric'   => 'La latitud debe ser un número.',
            'longitude.numeric'  => 'La longitud debe ser un número.',
            'latitude.between'   => $outside,
            'longitude.between'  => $outside,
        ];
    }

    /** Expresión SQL que ignora mayúsculas y tildes (portable: SQLite y PostgreSQL). */
    public const ACCENTS = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u',
    ];

    public static function foldSql(string $column): string
    {
        $expr = $column;
        foreach (self::ACCENTS as $from => $to) {
            $expr = "REPLACE($expr, '$from', '$to')";
        }

        return "LOWER($expr)";
    }

    public static function fold(string $text): string
    {
        return mb_strtolower(strtr($text, self::ACCENTS));
    }
}
