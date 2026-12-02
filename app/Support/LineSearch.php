<?php

namespace App\Support;

use App\Models\Line;

/** Buscador de líneas: SOLO por identificador (para las paradas está el filtro "Parada"). */
class LineSearch
{
    private const IGNORED = ['linea', 'lineas'];

    /** @return string[] términos sin mayúsculas ni tildes, sin "línea"/"líneas"/"l." */
    public static function terms(string $q): array
    {
        $q = preg_replace('/(?<!\p{L})l\./u', ' ', Fold::text(trim($q)));

        return array_values(array_diff(preg_split('/[\/\s,]+/u', $q, -1, PREG_SPLIT_NO_EMPTY), self::IGNORED));
    }

    /**
     * El término es el identificador o su prefijo. Una palabra no coincide con otra más larga:
     * "A" no encuentra "ALTO" (si el término acaba en letra, no puede seguir otra letra).
     */
    public static function matches(string $identifier, string $term): bool
    {
        $key = LineIdentifier::key($identifier);

        if (! str_starts_with($key, $term)) {
            return false;
        }

        $rest = substr($key, strlen($term));

        return $rest === '' || ! (preg_match('/\p{L}$/u', $term) && preg_match('/^\p{L}/u', $rest));
    }

    /**
     * Ids (de la fila y de su pareja) de las líneas con algún identificador que coincide.
     *
     * @param  string[]  $terms
     * @return int[]
     */
    public static function lineIds(array $terms): array
    {
        return Line::get(['id', 'name', 'pair_id'])
            ->filter(fn (Line $l) => collect($terms)->contains(fn (string $t) => self::matches($l->name, $t)))
            ->flatMap(fn (Line $l) => array_filter([$l->id, $l->pair_id]))
            ->unique()->values()->all();
    }
}
