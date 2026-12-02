<?php

namespace App\Support;

/** Comparación sin mayúsculas ni tildes (portable: SQLite y PostgreSQL). */
class Fold
{
    public const ACCENTS = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u',
    ];

    /** Expresión SQL equivalente a fold() aplicada a una columna. */
    public static function sql(string $column): string
    {
        $expr = $column;
        foreach (self::ACCENTS as $from => $to) {
            $expr = "REPLACE($expr, '$from', '$to')";
        }

        return "LOWER($expr)";
    }

    public static function text(string $text): string
    {
        return mb_strtolower(strtr($text, self::ACCENTS));
    }

    /** Patrón LIKE (con ESCAPE '!') para buscar $text en cualquier parte. */
    public static function like(string $text): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], self::text($text)).'%';
    }

    /** Nombre sin espacios sobrantes (también internos). */
    public static function name(mixed $value): mixed
    {
        return is_string($value) ? trim(preg_replace('/\s+/u', ' ', $value)) : $value;
    }
}
