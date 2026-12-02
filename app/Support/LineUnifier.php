<?php

namespace App\Support;

use App\Models\Line;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Unión manual de una ida y una vuelta sueltas (datos antiguos). La usan lines:pair y la pantalla. */
class LineUnifier
{
    /** ¿Ya son pareja entre sí? */
    public static function joined(Line $ida, Line $vuelta): bool
    {
        return $ida->pair_id === $vuelta->id && $vuelta->pair_id === $ida->id;
    }

    /** Lanza ValidationException (claves ida / vuelta) si no se pueden unir. */
    public static function validate(Line $ida, Line $vuelta): void
    {
        $errors = [];

        foreach (['ida' => $ida, 'vuelta' => $vuelta] as $direction => $row) {
            if ($row->pair_id !== null) {
                $errors[$direction] = "La fila {$row->name} ya pertenece a la línea {$row->label}.";
            } elseif ($row->direction !== $direction) {
                $errors[$direction] = "La fila {$row->name} no es una $direction.";
            }
        }

        if ($errors === []) {
            $errors = LineIdentifier::takenErrors(['ida' => $ida->name, 'vuelta' => $vuelta->name], [$ida->id, $vuelta->id]);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Une las dos filas; color y estado quedan como los de la ida.
     * Devuelve false si ya estaban unidas (no cambia nada).
     */
    public static function join(Line $ida, Line $vuelta): bool
    {
        return DB::transaction(function () use ($ida, $vuelta) {
            LineIdentifier::lock();
            $ida->refresh();
            $vuelta->refresh();

            if (self::joined($ida, $vuelta)) {
                return false;
            }

            self::validate($ida, $vuelta);
            LinePairing::link($ida, $vuelta);
            $vuelta->update(['color' => $ida->color, 'active' => $ida->active]);

            return true;
        });
    }
}
