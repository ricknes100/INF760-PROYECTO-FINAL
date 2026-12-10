<?php

namespace App\Console\Commands;

use App\Models\Line;
use App\Support\RouteCoverage;
use Illuminate\Console\Command;

class CheckLineRoutes extends Command
{
    protected $signature = 'lines:check-routes';

    protected $description = 'Lista (solo lectura) los trazos que no pasan por sus paradas y los pares de paradas sin tramo';

    public function handle(): int
    {
        $directions = 0;
        $lines = [];
        $checked = 0;
        $unlinked = 0;
        $unlinkedLines = [];

        $rows = Line::with(['route.stops' => fn ($q) => $q->orderBy('route_stop.stop_order'), 'route.segments', 'pair'])->orderBy('name')->orderBy('id')->get();

        foreach ($rows as $line) {
            $stops = $line->route?->stops;
            if (! $stops || $stops->isEmpty()) {
                continue;
            }

            $checked++;

            // Pares de paradas consecutivas sin tramo registrado.
            $linked = $line->route->segments->map(fn ($s) => (int) $s->pivot->order)->all();
            foreach ($stops->values()->sliding(2)->values() as $i => $pair) {
                if (in_array($i + 1, $linked, true)) {
                    continue;
                }
                [$from, $to] = $pair->values()->all();
                $unlinked++;
                $unlinkedLines[min($line->id, $line->pair_id ?? $line->id)] = true;
                $this->line("{$line->label} · {$line->direction} · sin tramo: {$from->name} → {$to->name}");
            }

            $problems = RouteCoverage::check($line->route->path ?? [], $stops->toArray());
            if ($problems === []) {
                continue;
            }

            $directions++;
            $lines[min($line->id, $line->pair_id ?? $line->id)] = true;

            foreach ($problems as $p) {
                $detail = match (true) {
                    $p['kind'] === 'orden' => 'orden (fuera de orden)',
                    $p['distance_m'] === null => 'lejos (sin trazo)',
                    default => "lejos ({$p['distance_m']} m)",
                };
                $this->line("{$line->label} · {$line->direction} · {$p['name']} · $detail");
            }
        }

        $this->info("Sentidos revisados: $checked. Con problemas: $directions (en ".count($lines).' líneas).');
        $this->info("Pares de paradas sin tramo: $unlinked (en ".count($unlinkedLines).' líneas).');

        return self::SUCCESS;   // informativo
    }
}
