<?php

namespace App\Console\Commands;

use App\Models\Line;
use App\Support\LineIdentifier;
use Illuminate\Console\Command;

class CheckLines extends Command
{
    protected $signature = 'lines:check';

    protected $description = 'Verifica (solo lectura) las parejas ida/vuelta y los identificadores de las líneas';

    public function handle(): int
    {
        $problems = $this->problems();

        foreach ($problems as $problem) {
            $this->line($problem);
        }

        if ($problems !== []) {
            $this->error('Problemas encontrados: '.count($problems).'.');

            return self::FAILURE;
        }

        $this->info('Líneas correctas: parejas mutuas, sentidos opuestos e identificadores válidos y sin repetir.');

        return self::SUCCESS;
    }

    /** @return string[] */
    private function problems(): array
    {
        $rows = Line::orderBy('id')->get(['id', 'name', 'direction', 'pair_id'])->keyBy('id');
        $mutual = fn (Line $r) => $r->pair_id !== null && $r->pair_id !== $r->id && $rows->get($r->pair_id)?->pair_id === $r->id;
        $problems = [];

        foreach ($rows as $row) {
            $who = "#{$row->id} {$row->name} ({$row->direction})";

            if ($row->pair_id === null) {
                $problems[] = "Sin pareja: $who.";
            } elseif (! $mutual($row)) {
                $problems[] = "Pareja no mutua: $who apunta a #{$row->pair_id}.";
            } elseif ($rows[$row->pair_id]->direction === $row->direction && $row->id < $row->pair_id) {
                $problems[] = "Mismo sentido en la pareja: $who y #{$row->pair_id}.";
            }

            if ($error = LineIdentifier::formatError($row->name)) {
                $problems[] = "Formato inválido: $who. $error";
            } elseif (LineIdentifier::normalize($row->name) !== $row->name) {
                $problems[] = "Formato inválido: $who. Debe guardarse en mayúsculas y sin espacios.";
            }
        }

        foreach ($rows->groupBy(fn (Line $r) => LineIdentifier::key($r->name)) as $same) {
            $lines = $same->map(fn (Line $r) => $mutual($r) ? min($r->id, $r->pair_id) : $r->id)->unique();
            if ($lines->count() > 1) {
                $problems[] = "Identificador en más de una línea: {$same->first()->name} (filas #".$same->pluck('id')->implode(', #').').';
            }
        }

        return $problems;
    }
}
