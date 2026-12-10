<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSegmentRequest;
use App\Http\Requests\UpdateSegmentRequest;
use App\Models\Segment;
use App\Models\Stop;
use App\Support\Fold;
use App\Support\SegmentCandidates;
use App\Support\SegmentWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Tramos: caminos reutilizables entre dos paradas. Las líneas guardan una copia del trazo. */
class SegmentController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request): Response|RedirectResponse
    {
        $filters = $request->validate([
            'q'           => ['nullable', 'string', 'max:100'],
            'origin'      => ['nullable', 'integer', 'min:1'],
            'destination' => ['nullable', 'integer', 'min:1'],
            'status'      => ['nullable', 'in:disponible,no_disponible'],
            'page'        => ['nullable', 'integer', 'min:1'],
        ]);

        $q = trim($filters['q'] ?? '');
        $origin = $filters['origin'] ?? null;
        $destination = $filters['destination'] ?? null;
        $status = $filters['status'] ?? '';

        $query = Segment::query()
            ->with(['originStop', 'destinationStop', 'waypoints'])
            ->withCount('routes')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], Fold::text($q)).'%';
                $match = fn ($w) => $w->whereRaw(Fold::sql('name')." LIKE ? ESCAPE '!'", [$like]);
                $query->where(fn ($w) => $w
                    ->where(fn ($n) => $match($n))
                    ->orWhereHas('originStop', $match)
                    ->orWhereHas('destinationStop', $match));
            })
            ->when($origin, fn ($query) => $query->where('origin_stop_id', $origin))
            ->when($destination, fn ($query) => $query->where('destination_stop_id', $destination))
            ->when($status !== '', fn ($query) => $query->where('available', $status === 'disponible'))
            ->orderBy('name')
            ->orderBy('id');

        $segments = $query->paginate(self::PER_PAGE)->withQueryString();

        if ($segments->isEmpty() && $segments->currentPage() > 1) {
            return redirect()->route('segments.index', array_filter([
                'q' => $q ?: null, 'origin' => $origin, 'destination' => $destination, 'status' => $status ?: null,
                'page' => $segments->lastPage() > 1 ? $segments->lastPage() : null,
            ]));
        }

        $segments->through(fn (Segment $s) => $this->row($s));

        return Inertia::render('Segments/Index', [
            'segments' => $segments,
            'minWaypoints' => Segment::MIN_WAYPOINTS,
            'stops'    => Stop::select('id', 'name', 'latitude', 'longitude')->orderBy('name')->get(),
            'filters'  => [
                'q' => $q, 'origin' => $origin ? (int) $origin : '',
                'destination' => $destination ? (int) $destination : '', 'status' => $status,
            ],
        ]);
    }

    /** Detalle: trazo completo y las líneas cuyas rutas salieron de este tramo. */
    public function show(Segment $segment): JsonResponse
    {
        $segment->load(['originStop', 'destinationStop', 'waypoints', 'routes.line.pair'])->loadCount('routes');

        return response()->json($this->row($segment) + [
            'points' => $segment->polyline(),
            'lines'  => $segment->routes
                ->filter(fn ($route) => $route->line !== null)
                ->map(fn ($route) => [
                    'label'     => $route->line->label,
                    'direction' => $route->line->direction,
                    'reversed'  => (bool) $route->pivot->reversed,
                ])
                ->unique()
                ->sortBy(fn ($l) => $l['label'].$l['direction'])
                ->values(),
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'integer', 'exists:stops,id'],
            'to'   => ['required', 'integer', 'exists:stops,id', 'different:from'],
        ], [
            'to.different' => 'El origen y el destino deben ser distintos.',
            'from.exists'  => 'La parada de origen no existe.',
            'to.exists'    => 'La parada de destino no existe.',
        ]);

        return response()->json(SegmentCandidates::between((int) $data['from'], (int) $data['to']));
    }

    /** Paradas alcanzables desde una dada, para filtrar el mapa del editor de líneas. */
    public function next(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['required', 'integer', 'exists:stops,id']]);

        return response()->json(SegmentCandidates::reachable((int) $data['from']));
    }

    public function store(StoreSegmentRequest $request): RedirectResponse
    {
        SegmentWriter::save(new Segment, $request->validated());

        return back(fallback: route('segments.index'))->with('success', 'Tramo registrado correctamente.');
    }

    public function update(UpdateSegmentRequest $request, Segment $segment): RedirectResponse
    {
        SegmentWriter::save($segment, $request->validated());

        return back(fallback: route('segments.index'))
            ->with('success', 'Tramo actualizado. Las líneas ya guardadas no cambian.');
    }

    /** Borra el tramo y sus vínculos; el trazo guardado en las rutas no cambia. */
    public function destroy(Segment $segment): RedirectResponse
    {
        $segment->delete();

        return back(fallback: route('segments.index'))
            ->with('success', 'Tramo eliminado. Las líneas ya guardadas no cambian.');
    }

    private function row(Segment $s): array
    {
        return [
            'id'          => $s->id,
            'name'        => $s->name,
            'origin'      => ['id' => $s->originStop->id, 'name' => $s->originStop->name],
            'destination' => ['id' => $s->destinationStop->id, 'name' => $s->destinationStop->name],
            'distance_km' => (float) $s->distance_km,
            'waypoints'   => $s->waypoints->map(fn ($w) => ['lat' => $w->latitude, 'lng' => $w->longitude])->all(),
            'is_default'  => $s->is_default,
            'available'   => $s->available,
            'uses'        => (int) $s->routes_count,
        ];
    }
}
