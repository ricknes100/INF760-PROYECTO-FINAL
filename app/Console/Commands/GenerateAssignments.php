<?php

namespace App\Console\Commands;

use App\Support\AssignmentGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class GenerateAssignments extends Command
{
    protected $signature = 'assignments:generate {--date= : Fecha (YYYY-MM-DD); por defecto hoy}';

    protected $description = 'Genera la asignación cíclica de líneas del día (idempotente)';

    public function handle(AssignmentGenerator $generator): int
    {
        try {
            $date = $this->option('date')
                ? Carbon::createFromFormat('!Y-m-d', $this->option('date'))
                : today();
        } catch (\Throwable) {
            $this->error('Fecha inválida. Usa el formato YYYY-MM-DD.');

            return self::INVALID;
        }

        $result = $generator->generate($date);

        $result['created']
            ? $this->info("Asignación del {$date->toDateString()} generada: {$result['count']} afiliados.")
            : $this->warn("No se generó la asignación del {$date->toDateString()} (ya existe o no hay líneas/afiliados elegibles).");

        return self::SUCCESS;
    }
}
