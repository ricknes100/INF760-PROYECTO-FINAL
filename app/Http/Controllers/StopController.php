<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStopRequest;
use App\Http\Requests\UpdateStopRequest;
use App\Models\Stop;
use App\Support\StopRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StopController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request): Response|RedirectResponse
    {
        abort_unless($request->user()->can('stops.view'), 403);

        $filters = $request->validate([
            'q'    => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $q = trim($filters['q'] ?? '');
        $withLines = $request->user()->can('lines.view');

        $query = Stop::query()
            ->orderBy('name')
            ->orderBy('id')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], StopRules::fold($q)).'%';
                $query->whereRaw(StopRules::foldSql('name')." LIKE ? ESCAPE '!'", [$like]);
            })
            ->when($withLines, fn ($query) => $query->with([
                'routes.line:id,name,direction,color,active,pair_id', 'routes.line.pair:id,name,direction,pair_id',
            ]));

        $stops = $query->paginate(self::PER_PAGE)->withQueryString();

        // Página fuera de rango (p. ej. tras eliminar o filtrar): vuelve a la última válida.
        if ($stops->isEmpty() && $stops->currentPage() > 1) {
            return redirect()->route('stops.index', array_filter([
                'q'    => $q ?: null,
                'page' => $stops->lastPage() > 1 ? $stops->lastPage() : null,
            ]));
        }

        $totals = $withLines ? $this->stopTotals($stops->getCollection()) : [];

        $stops->through(fn (Stop $stop) => [
            'id'         => $stop->id,
            'name'       => $stop->name,
            'latitude'   => $stop->latitude,
            'longitude'  => $stop->longitude,
            'created_at' => $stop->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            'lines'      => $withLines ? $this->groupLines($stop, $totals) : [],
        ]);

        return Inertia::render('Stops/Index', [
            'stops'   => $stops,
            'filters' => ['q' => $q],
        ]);
    }

    public function store(StoreStopRequest $request): RedirectResponse
    {
        Stop::create($request->validated());

        return redirect()
            ->route('stops.index')
            ->with('success', 'Parada registrada correctamente.');
    }

    public function update(UpdateStopRequest $request, Stop $stop): RedirectResponse
    {
        $stop->update($request->validated());

        return back()->with('success', 'Parada actualizada correctamente.');
    }

    /** No se elimina una parada en uso: es extremo de un tramo o parte del recorrido de una línea. */
    public function destroy(Stop $stop): RedirectResponse
    {
        $segments = $stop->segmentsFrom()->count() + $stop->segmentsTo()->count();

        if ($segments > 0) {
            return back()->withErrors(['stop' => "No se puede eliminar: es origen o destino de {$segments} tramo(s)."]);
        }

        if ($stop->routes()->exists()) {
            return back()->withErrors(['stop' => 'No se puede eliminar: la parada forma parte del recorrido de una línea.']);
        }

        $stop->delete();

        return redirect()->route('stops.index')->with('success', 'Parada eliminada correctamente.');
    }

    /** Total de paradas por ruta (una sola consulta agregada). */
    private function stopTotals($stops): array
    {
        $routeIds = $stops->flatMap(fn (Stop $s) => $s->routes->pluck('id'))->unique()->values();
        if ($routeIds->isEmpty()) {
            return [];
        }

        return DB::table('route_stop')
            ->whereIn('route_id', $routeIds)
            ->groupBy('route_id')
            ->selectRaw('route_id, COUNT(*) as total')
            ->pluck('total', 'route_id')
            ->all();
    }

    /** Líneas de la parada, una por pareja (ida y vuelta juntas). */
    private function groupLines(Stop $stop, array $totals): array
    {
        return $stop->routes
            ->filter(fn ($route) => $route->line !== null)
            ->groupBy(fn ($route) => min($route->line->id, $route->line->pair_id ?? $route->line->id))   // una línea = su pareja ida/vuelta
            ->map(function ($routes) use ($totals) {
                $first = $routes->sortBy(fn ($r) => $r->line->direction === 'ida' ? 0 : 1)->first()->line;
                return [
                    'id'         => min($first->id, $first->pair_id ?? $first->id),
                    'label'      => $first->label,
                    'color'      => $first->color,
                    'active'     => (bool) $first->active,
                    'directions' => $routes
                        ->sortBy(fn ($r) => $r->line->direction === 'ida' ? 0 : 1)
                        ->map(fn ($r) => [
                            'direction'   => $r->line->direction,
                            'stop_order'  => (int) $r->pivot->stop_order,
                            'stops_total' => (int) ($totals[$r->id] ?? 0),
                            'stop_type'   => $r->pivot->stop_type,
                            'on_sign'     => (bool) $r->pivot->on_sign,
                        ])
                        ->values()
                        ->all(),
                ];
            })
            ->sortBy('label')
            ->values()
            ->all();
    }
}
