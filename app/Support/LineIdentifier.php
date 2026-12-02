<?php

namespace App\Support;

use App\Models\Line;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Identificador de un sentido de línea (lines.name): formato, comparación, etiqueta y regla 1:1
 * (cada identificador pertenece a UNA sola línea).
 *
 * Las comparaciones se hacen en PHP: LOWER() de SQLite no convierte letras como la Ñ.
 */
class LineIdentifier
{
    public const MAX = 10;

    /** Como se guarda: sin espacios alrededor y en mayúsculas. */
    public static function normalize(mixed $value): mixed
    {
        return is_string($value) ? mb_strtoupper(trim($value)) : $value;
    }

    /** Clave de comparación: sin mayúsculas, tildes ni espacios. */
    public static function key(?string $value): string
    {
        return Fold::text(preg_replace('/\s+/u', '', (string) $value));
    }

    /** Mensaje de error de formato, o null si es válido. */
    public static function formatError(string $value): ?string
    {
        return match (true) {
            str_contains(self::key($value), 'linea') => 'Escribe solo el identificador, sin la palabra "línea".',
            mb_strlen($value) > self::MAX => 'El identificador no puede tener más de '.self::MAX.' caracteres.',
            ! preg_match('/^[\p{L}\p{N}-]+$/u', $value) => 'El identificador solo admite letras, números y guion (sin espacios ni "/").',
            default => null,
        };
    }

    /** "J" si ida y vuelta coinciden; "X/B" (ida primero) si no. */
    public static function label(?string $ida, ?string $vuelta): string
    {
        if ($ida === null || $vuelta === null) {
            return (string) ($ida ?? $vuelta);
        }

        return self::key($ida) === self::key($vuelta) ? $ida : "$ida/$vuelta";
    }

    /** Todas las filas de `lines` con su pareja cargada. */
    private static function rows(): Collection
    {
        return Line::with('pair')->orderBy('id')->get();
    }

    /** @return array<int, string> etiqueta de la línea por id de CUALQUIERA de sus filas */
    public static function labels(): array
    {
        return self::rows()->mapWithKeys(fn (Line $l) => [$l->id => $l->label])->all();
    }

    /** @return array<int, array{id: int, label: string}> una opción por línea (id de la representante) */
    public static function options(): array
    {
        return Line::representatives()->with('pair')->orderBy('name')->orderBy('id')->get()
            ->map(fn (Line $l) => ['id' => $l->id, 'label' => $l->label])->all();
    }

    /** @return array<string, array{label: string, ids: int[]}> dueño de cada identificador, por clave */
    public static function owners(): array
    {
        $owners = [];
        foreach (self::rows() as $row) {
            $key = self::key($row->name);
            $owners[$key]['label'] ??= $row->label;
            $owners[$key]['ids'] = array_values(array_unique(array_merge(
                $owners[$key]['ids'] ?? [],
                array_filter([$row->id, $row->pair_id])
            )));
        }

        return $owners;
    }

    /**
     * Identificadores que ya pertenecen a otra línea.
     *
     * @param  array<string, string>  $identifiers  campo del formulario => identificador
     * @param  array<int, int|null>  $ownIds  filas de la línea que se edita
     * @return array<string, string> campo => mensaje
     */
    public static function takenErrors(array $identifiers, array $ownIds = []): array
    {
        $owners = self::owners();
        $own = array_filter($ownIds);
        $errors = [];

        foreach ($identifiers as $field => $identifier) {
            $owner = $owners[self::key($identifier)] ?? null;
            if ($owner === null || array_diff($owner['ids'], $own) === []) {
                continue;
            }

            $errors[$field] = self::key($owner['label']) === self::key($identifier)
                ? "El identificador $identifier ya está en uso."
                : "El identificador $identifier ya pertenece a la línea {$owner['label']}; cada identificador solo puede pertenecer a una línea.";
        }

        return $errors;
    }

    /**
     * Serializa las escrituras de identificadores. Debe ser lo primero dentro de la transacción:
     * bloquear filas no basta, porque el identificador nuevo todavía no existe.
     */
    public static function lock(): void
    {
        match (DB::connection()->getDriverName()) {
            'pgsql' => DB::statement('LOCK TABLE lines IN SHARE ROW EXCLUSIVE MODE'),
            // SQLite: una escritura (aunque no toque filas) toma el bloqueo de escritura.
            'sqlite' => DB::table('lines')->whereRaw('1 = 0')->update(['active' => false]),
            default => Line::query()->lockForUpdate()->get(['id']),
        };
    }
}
