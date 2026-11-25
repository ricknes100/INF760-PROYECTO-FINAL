<?php

namespace App\Support;

/** Hora diaria programada de la asignación (ASSIGNMENT_TIME), validada. */
class AssignmentSchedule
{
    public const DEFAULT_TIME = '00:05';

    /** HH:MM (24 h); si el valor configurado no es válido, cae a 00:05. */
    public static function time(): string
    {
        $time = config('sindicato.assignment_time');

        return is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)
            ? $time
            : self::DEFAULT_TIME;
    }
}
