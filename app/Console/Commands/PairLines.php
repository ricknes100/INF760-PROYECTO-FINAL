<?php

namespace App\Console\Commands;

use App\Support\LinePairing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class PairLines extends Command
{
    protected $signature = 'lines:pair {--dry-run : Solo reporta, sin guardar} {--complete : Crea la dirección faltante (copia invertida) de las líneas sin pareja}';

    protected $description = 'Enlaza la ida y la vuelta de cada línea (pair_id) y reporta las que no tienen pareja';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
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
}
