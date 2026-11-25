<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLineRequest;
use App\Http\Requests\UpdateLineRequest;
use App\Models\Line;
use App\Models\Stop;
use App\Support\Geo;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class LineController extends Controller
{
    public function index()
    {
        // Todas las paradas de la ruta, en orden (origen/destino salen en el listado).
        $lines = Line::with(['route.stops' => fn ($q) => $q->orderBy('route_stop.stop_order')])
            ->orderBy('name')
            ->paginate(16);

        $availableStops = Stop::select('id', 'name', 'latitude', 'longitude')->get();

        return Inertia::render('Lines/Index', compact('lines', 'availableStops'));
    }

    public function store(StoreLineRequest $request)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data) {
            $line = Line::create([
                'name'      => $data['name'],
                'direction' => $data['direction'],
                'color'     => $data['color'] ?? '000',
                'active'    => $data['active'] ?? true,
            ]);

            $route = $line->route()->create([
                'distance_km' => Geo::distanceKm($data['route']),
                'available'   => true,
            ]);

            $route->stops()->sync($this->pivotData($data['selectedStops']));
        });

        return redirect()
            ->route('lines.index')
            ->with('success', 'Línea creada correctamente.');
    }

    public function update(UpdateLineRequest $request, Line $line)
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $line) {
            $line->update(collect($data)->only(['name', 'direction', 'color', 'active'])->all());

            $route = $line->route ?? $line->route()->create(['distance_km' => 0, 'available' => true]);

            if (isset($data['route'])) {
                $route->update(['distance_km' => Geo::distanceKm($data['route'])]);
            }

            if (isset($data['selectedStops'])) {
                $route->stops()->sync($this->pivotData($data['selectedStops']));
            }
        });

        return redirect()
            ->route('lines.index')
            ->with('success', 'Línea actualizada correctamente.');
    }

    /**
     * Desactiva la línea (no se borra: conserva historial de asignaciones).
     */
    public function destroy(Line $line)
    {
        $line->update(['active' => false]);

        return redirect()
            ->route('lines.index')
            ->with('success', 'Línea desactivada correctamente.');
    }

    /**
     * Datos del pivote route_stop: el orden es el del arreglo recibido;
     * la primera es origen, la última destino; inBanner marca las del cartel.
     */
    private function pivotData(array $stops): array
    {
        $last = count($stops) - 1;
        $pivot = [];

        foreach (array_values($stops) as $i => $stop) {
            $pivot[$stop['id']] = [
                'stop_type'  => match (true) {
                    $i === 0     => 'origen',
                    $i === $last => 'destino',
                    default      => 'intermedio',
                },
                'stop_order' => $i + 1,
                'on_sign'    => (bool) ($stop['inBanner'] ?? false),
            ];
        }

        return $pivot;
    }
}
