<?php

namespace App\Console\Commands;

use App\Models\Route;
use App\Models\Segment;
use App\Support\Fold;
use App\Support\RouteCoverage;
use App\Support\SegmentWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExtractSegments extends Command
{
    protected $signature = 'segments:extract {--dry-run : Solo lista lo que haría}';

    protected $description = 'Crea tramos a partir de los trazos de las líneas que cubren sus paradas (idempotente)';

    /** Distancia máxima (km) para considerar que un vértice del trazo es la parada. */
    private const NEAR_KM = RouteCoverage::TOLERANCE_M / 1000;

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $created = 0;
        $linked = 0;
        $planned = [];   // para no repetir en --dry-run

        $routes = Route::with(['line.pair', 'segments', 'stops' => fn ($q) => $q->orderBy('route_stop.stop_order')])->orderBy('id')->get();

        foreach ($routes as $route) {
            $path = $route->path ?? [];
            $stops = $route->stops->values();

            if ($stops->count() < 2 || count($path) < 2 || RouteCoverage::check($path, $stops->toArray()) !== []) {
                continue;
            }

            $anchors = $this->anchors($path, $stops->all());

            for ($i = 0; $i < $stops->count() - 1; $i++) {
                [$from, $to, $a, $b] = [$stops[$i], $stops[$i + 1], $anchors[$i], $anchors[$i + 1]];

                if ($a === null || $b === null || $b - $a - 1 < Segment::MIN_WAYPOINTS || $route->segments->contains(fn ($s) => (int) $s->pivot->order === $i + 1)) {
                    continue;
                }

                $inner = array_slice($path, $a + 1, $b - $a - 1);
                $signature = $from->id.'-'.$to->id.'-'.$this->signature($inner);

                $segment = Segment::with('waypoints')
                    ->where('origin_stop_id', $from->id)->where('destination_stop_id', $to->id)->get()
                    ->first(fn (Segment $s) => $this->signature($s->waypoints->map(fn ($w) => ['lat' => $w->latitude, 'lng' => $w->longitude])->all()) === $this->signature($inner));

                if (! $segment && ! isset($planned[$signature])) {
                    $name = $this->name($from->name, $to->name, $planned);
                    $planned[$signature] = $name;
                    $created++;
                    $this->line("Nuevo tramo «{$name}» ({$route->line?->label} · {$route->line?->direction}, ".count($inner).' puntos de paso)');

                    if (! $dry) {
                        $segment = SegmentWriter::save(new Segment, [
                            'name' => $name, 'origin_stop_id' => $from->id, 'destination_stop_id' => $to->id,
                            'waypoints' => $inner, 'available' => true,
                            'is_default' => ! Segment::where('origin_stop_id', $from->id)->where('destination_stop_id', $to->id)->where('is_default', true)->exists(),
                        ]);
                    }
                }

                $linked++;

                if (! $dry && $segment) {
                    DB::table('route_segment')->insert([
                        'route_id' => $route->id, 'segment_id' => $segment->id, 'order' => $i + 1,
                        'reversed' => false, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }

        $this->info(($dry ? '[simulación] ' : '')."Tramos nuevos: $created. Vínculos con rutas: $linked.");

        return self::SUCCESS;
    }

    /** Índice del vértice del trazo más cercano a cada parada, avanzando en orden (null si no hay). */
    private function anchors(array $path, array $stops): array
    {
        $anchors = [];
        $cursor = 0;

        foreach ($stops as $stop) {
            $best = null;
            $bestKm = self::NEAR_KM;

            for ($j = $cursor; $j < count($path); $j++) {
                $km = $this->km($path[$j], (float) $stop->latitude, (float) $stop->longitude);

                if ($km <= $bestKm) {
                    [$best, $bestKm] = [$j, $km];
                } elseif ($best !== null && $km > self::NEAR_KM) {
                    break;   // ya pasó de largo
                }
            }

            $anchors[] = $best;
            $cursor = $best ?? $cursor;
        }

        return $anchors;
    }

    private function km(array $p, float $lat, float $lng): float
    {
        $x = ((float) $p['lng'] - $lng) * cos(deg2rad($lat)) * 111.320;
        $y = ((float) $p['lat'] - $lat) * 110.540;

        return hypot($x, $y);
    }

    private function signature(array $points): string
    {
        return implode(';', array_map(fn ($p) => round((float) $p['lat'], 6).','.round((float) $p['lng'], 6), $points));
    }

    /** «A → B», con un número si ya está tomado; máximo 60 caracteres. */
    private function name(string $from, string $to, array $planned): string
    {
        $taken = Segment::pluck('name')->concat(array_values($planned))->map(fn ($n) => Fold::text($n))->all();

        for ($n = 1; ; $n++) {
            $suffix = $n === 1 ? '' : " ($n)";
            $name = Str::limit("$from → $to", 60 - mb_strlen($suffix), '').$suffix;

            if (! in_array(Fold::text($name), $taken, true)) {
                return $name;
            }
        }
    }
}
