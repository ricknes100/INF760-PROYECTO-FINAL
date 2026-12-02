<?php

namespace App\Console\Commands;

use App\Models\Line;
use App\Support\LineIdentifier;
use App\Support\LinePairing;
use App\Support\LineUnifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;

class PairLines extends Command
{
    protected $signature = 'lines:pair {--dry-run : Solo reporta, sin guardar} {--complete : Crea la dirección faltante (copia invertida) de las líneas sin pareja} {--ida= : Identificador o #id de la ida suelta a unir} {--vuelta= : Identificador o #id de la vuelta suelta a unir}';

    protected $description = 'Enlaza la ida y la vuelta de cada línea (pair_id) y reporta las que no tienen pareja';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        if ($this->option('ida') !== null || $this->option('vuelta') !== null) {
            return $this->joinManually($dry);
        }

        $report = LinePairing::backfill($dry);

        $this->info(($dry ? '[simulación] ' : '').'Líneas enlazadas ahora: '.count($report['linked']).'; ya enlazadas: '.$report['already'].'.');
        foreach ($report['linked'] as $name) {
            $this->line("  enlazada: $name");
        }

        foreach ($report['unpaired'] as $row) {
            $missing = $row['direction'] === 'ida' ? 'vuelta' : 'ida';
            $this->warn("Sin pareja: {$row['name']} (solo {$row['direction']}). Propuesta: crear la {$missing} como copia invertida (--complete).");
        }
        foreach ($report['duplicates'] as $name) {
            $this->error("Nombre con más de dos filas o sentido repetido: $name. Revísalo a mano.");
        }
        foreach ($report['same_direction'] as $name) {
            $this->error("Pareja con el mismo sentido: $name. Revísalo a mano.");
        }

        if ($this->option('complete') && $report['unpaired'] !== []) {
            // lines:prepare crea la fila faltante como copia invertida y la enlaza.
            Artisan::call('lines:prepare', $dry ? ['--dry-run' => true] : [], $this->output);
        }

        return ($report['duplicates'] || $report['same_direction']) ? self::FAILURE : self::SUCCESS;
    }

    private function joinManually(bool $dry): int
    {
        if (blank($this->option('ida')) || blank($this->option('vuelta'))) {
            $this->error('Indica las dos opciones: --ida y --vuelta.');

            return self::FAILURE;
        }

        $ida = $this->find((string) $this->option('ida'), 'ida');
        $vuelta = $this->find((string) $this->option('vuelta'), 'vuelta');
        if (! $ida || ! $vuelta) {
            return self::FAILURE;
        }

        try {
            if (LineUnifier::joined($ida, $vuelta)) {
                $this->info('Esas filas ya estaban unidas: no se cambió nada.');

                return self::SUCCESS;
            }

            if ($dry) {
                LineUnifier::validate($ida, $vuelta);
            } else {
                LineUnifier::join($ida, $vuelta);
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                $this->error($messages[0]);
            }

            return self::FAILURE;
        }

        $this->info(($dry ? '[simulación] ' : '').'Unidas: '.LineIdentifier::label($ida->name, $vuelta->name).'.');

        return self::SUCCESS;
    }

    /** Fila por identificador (se prefiere la del sentido pedido) o por id (#15 o 15). */
    private function find(string $value, string $direction): ?Line
    {
        if (str_starts_with($value, '#')) {
            $row = Line::find((int) substr($value, 1));
        } else {
            $key = LineIdentifier::key($value);
            $named = Line::orderBy('id')->get()->filter(fn (Line $l) => LineIdentifier::key($l->name) === $key);
            $byName = $named->firstWhere('direction', $direction) ?? $named->first();
            $byId = ctype_digit($value) ? Line::find((int) $value) : null;

            if ($byName && $byId && $byName->id !== $byId->id) {
                $this->error("\"$value\" es a la vez un identificador y un id. Para el id escribe #$value.");

                return null;
            }

            $row = $byName ?? $byId;
        }

        if (! $row) {
            $this->error("No existe la $direction \"$value\".");
        }

        return $row;
    }
}
