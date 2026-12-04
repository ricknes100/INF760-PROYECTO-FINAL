<?php

namespace App\Console\Commands;

use App\Models\Line;
use App\Support\RouteCoverage;
use Illuminate\Console\Command;

class CheckLineRoutes extends Command
{
    protected $signature = 'lines:check-routes';

    protected $description = 'Lista (solo lectura) los sentidos cuyo trazo guardado no pasa por todas sus paradas';

    public function handle(): int
    {
        $directions = 0;
        $lines = [];
        $checked = 0;

        $rows = Line::with(['route.stops' => fn ($q) => $q->orderBy('route_stop.stop_order'), 'pair'])->orderBy('name')->orderBy('id')->get();

        foreach ($rows as $line) {
            $stops = $line->route?->stops;
            if (! $stops || $stops->isEmpty()) {
                continue;
            }

            $checked++;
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

        return self::SUCCESS;   // informativo
    }
}
