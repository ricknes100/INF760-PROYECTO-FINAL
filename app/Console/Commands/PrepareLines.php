<?php

namespace App\Console\Commands;

use App\Models\Line;
use App\Support\Geo;
use App\Support\LineBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PrepareLines extends Command
{
    protected $signature = 'lines:prepare {--dry-run : Solo muestra qué se haría, sin guardar}';

    protected $description = 'Genera un trazo provisional (uniendo las paradas) en las rutas sin trazo y completa las líneas sin pareja ida/vuelta';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $paths = 0;
        $pairs = 0;

        DB::transaction(function () use ($dry, &$paths, &$pairs) {
            // 1) Trazo provisional para las rutas que no lo tienen.
            Line::with('route')->orderBy('id')->get()->each(function (Line $line) use ($dry, &$paths) {
                $route = $line->route;
                if (! $route || ! empty($route->path)) {
                    return;
                }

                $path = LineBuilder::pathFromStops($route);
                if (count($path) < 2) {
                    $this->warn("Línea {$line->name} ({$line->direction}): menos de 2 paradas, sin trazo provisional.");

                    return;
                }

                $paths++;
                $this->line("Trazo provisional: {$line->name} ({$line->direction}), ".count($path).' puntos.');

                if (! $dry) {
                    // La distancia ya guardada (dibujada por el usuario) se conserva; solo se calcula si era 0.
                    $route->update([
                        'path' => $path,
                        'distance_km' => (float) $route->distance_km > 0 ? $route->distance_km : Geo::distanceKm($path),
                    ]);
                }
            });

            // 2) Parejas faltantes: copia invertida de la fila existente.
            Line::with('route')->orderBy('id')->get()
                ->groupBy('name')
                ->each(function ($rows, $name) use ($dry, &$pairs) {
                    if ($rows->count() >= 2) {
                        return;
                    }

                    $line = $rows->first();
                    $missing = $line->direction === 'ida' ? 'vuelta' : 'ida';
                    $pairs++;
                    $this->line("Pareja faltante: {$name} ({$line->direction}) -> se crea la {$missing} invertida.");

                    if (! $dry) {
                        LineBuilder::createReversedPartner($line->fresh('route'));
                    }
                });
        });

        $this->info(($dry ? '[simulación] ' : '')."Trazos provisionales: $paths. Parejas completadas: $pairs.");

        return self::SUCCESS;
    }
}
