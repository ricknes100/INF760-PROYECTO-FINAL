<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLineRequest;
use App\Http\Requests\UpdateLineRequest;
use App\Models\Line;
use App\Models\Stop;
use App\Support\LineBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Una línea (p. ej. "A") son siempre dos filas de `lines`: ida y vuelta, unidas por el nombre.
 * El listado muestra una tarjeta por nombre y las ediciones afectan a las dos filas.
 */
class LineController extends Controller
{
    public function index()
    {
        // Se pagina por nombre de línea (una tarjeta = ida + vuelta).
        $names = Line::select('name')->groupBy('name')->orderBy('name')->paginate(16);

        // Consultas fijas (no dependen de la cantidad de líneas): filas + ruta + paradas, y asignados de hoy.
        $rows = Line::whereIn('name', $names->pluck('name'))
            ->with(['route.stops' => fn ($q) => $q->orderBy('route_stop.stop_order')])
            ->get()
            ->groupBy('name');

        $assigned = DB::table('line_member')
            ->where('date', now()->toDateString())
            ->where('status', 'aprobado')
            ->whereIn('line_id', $rows->flatten()->pluck('id'))
            ->selectRaw('line_id, count(*) as total')
            ->groupBy('line_id')
            ->pluck('total', 'line_id');

        $lines = $names->through(fn ($row) => $this->card($rows[$row->name] ?? collect(), $assigned));

        $availableStops = Stop::select('id', 'name', 'latitude', 'longitude')->orderBy('name')->get();

        return Inertia::render('Lines/Index', compact('lines', 'availableStops'));
    }

    public function store(StoreLineRequest $request)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data) {
            foreach (Line::DIRECTIONS as $direction) {
                $line = Line::create([
                    'name'      => $data['name'],
                    'direction' => $direction,
                    'color'     => $data['color'] ?? '000',
                    'active'    => $data['active'] ?? true,
                ]);

                LineBuilder::saveDirection($line, $data[$direction]['path'], $data[$direction]['stops']);
            }
        });

        return redirect()
            ->route('lines.index')
            ->with('success', 'Línea creada correctamente (ida y vuelta).');
    }

    public function update(UpdateLineRequest $request, Line $line)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $line) {
            $oldName = $line->name;

            // Nombre, color y estado se aplican a las dos filas de la línea.
            Line::where('name', $oldName)->update(collect($data)
                ->only(['name', 'color', 'active'])
                ->filter(fn ($v) => $v !== null)
                ->all());

            $rows = Line::where('name', $data['name'])->get()->keyBy('direction');

            foreach (Line::DIRECTIONS as $direction) {
                if (! isset($data[$direction])) {
                    continue;
                }

                $row = $rows[$direction] ?? Line::create([
                    'name'      => $data['name'],
                    'direction' => $direction,
                    'color'     => $rows->first()->color ?? ltrim($data['color'] ?? '000', '#'),
                    'active'    => $rows->first()->active ?? true,
                ]);

                LineBuilder::saveDirection($row, $data[$direction]['path'], $data[$direction]['stops']);
            }
        });

        return redirect()
            ->route('lines.index')
            ->with('success', 'Línea actualizada correctamente.');
    }

    /**
     * Desactiva la línea completa, ida y vuelta (no se borra: conserva historial de asignaciones).
     */
    public function destroy(Line $line)
    {
        Line::where('name', $line->name)->update(['active' => false]);

        return redirect()
            ->route('lines.index')
            ->with('success', 'Línea desactivada correctamente.');
    }

    /** Tarjeta de una línea: los dos sentidos y los afiliados asignados hoy (suma de ambas filas). */
    private function card(Collection $rows, Collection $assigned): array
    {
        $byDirection = $rows->keyBy('direction');
        $first = $rows->sortBy('id')->first();

        $total = $rows->sum(fn ($r) => (int) ($assigned[$r->id] ?? 0));

        return [
            'id'         => ($byDirection['ida'] ?? $first)->id,
            'name'       => $first->name,
            'color'      => $first->color,
            'active'     => $rows->every(fn ($r) => $r->active),
            'assigned'   => $total > 0 ? $total : null,   // null = sin asignaciones hoy ("—")
            'directions' => [
                'ida'    => isset($byDirection['ida']) ? $this->direction($byDirection['ida']) : null,
                'vuelta' => isset($byDirection['vuelta']) ? $this->direction($byDirection['vuelta']) : null,
            ],
        ];
    }

    private function direction(Line $line): array
    {
        $route = $line->route;
        $stops = $route?->stops ?? collect();   // ya vienen en orden

        return [
            'id'          => $line->id,
            'distance_km' => (float) ($route?->distance_km ?? 0),
            'path'        => $route?->path ?? [],
            'origin'      => $stops->first()?->name,
            'destination' => $stops->count() > 1 ? $stops->last()->name : null,
            'stops'       => $stops->map(fn ($s) => [
                'id'        => $s->id,
                'name'      => $s->name,
                'latitude'  => (float) $s->latitude,
                'longitude' => (float) $s->longitude,
                'order'     => (int) $s->pivot->stop_order,
                'type'      => $s->pivot->stop_type,
                'on_sign'   => (bool) $s->pivot->on_sign,
            ])->values()->all(),
        ];
    }
}
