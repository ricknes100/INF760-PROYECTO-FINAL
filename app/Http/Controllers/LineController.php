<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLineRequest;
use App\Http\Requests\UpdateLineRequest;
use App\Models\Line;
use App\Models\Stop;
use App\Support\LineBuilder;
use App\Support\LineIdentifier;
use App\Support\LinePairing;
use App\Support\LineSearch;
use App\Support\LineUnifier;
use App\Support\LineView;
use App\Support\RouteCoverage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Una línea (p. ej. "J" o "X/B") son siempre dos filas de `lines`: ida y vuelta, enlazadas por pair_id.
 * El listado muestra una tarjeta por línea (la fila "ida" la representa) y las ediciones
 * afectan a las dos filas a través de la pareja.
 */
class LineController extends Controller
{
    public const PER_PAGE = 12;

    public function index(Request $request): Response|RedirectResponse
    {
        $filters = $request->validate([
            'q'        => ['nullable', 'string', 'max:100'],
            'status'   => ['nullable', 'in:activa,inactiva'],
            'stop'     => ['nullable', 'integer', 'min:1'],
            'assigned' => ['nullable', 'in:con,sin'],
            'sort'     => ['nullable', 'in:name_asc,name_desc,assigned_desc'],
            'page'     => ['nullable', 'integer', 'min:1'],
        ]);

        $q = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? '';
        $stop = $filters['stop'] ?? null;
        $assigned = $filters['assigned'] ?? '';
        $sort = $filters['sort'] ?? 'name_asc';

        // Asignaciones aprobadas de hoy de la línea completa (fila representante o su pareja).
        $assignedToday = fn () => DB::table('line_member')
            ->whereRaw('line_member.line_id IN (lines.id, lines.pair_id)')
            ->where('line_member.status', 'aprobado')
            ->where('line_member.date', now()->toDateString());

        $terms = LineSearch::terms($q);

        $query = Line::query()
            ->representatives()
            ->select('lines.*')
            ->selectSub($assignedToday()->selectRaw('count(*)'), 'assigned_count')
            ->when($terms !== [], fn ($query) => $query->whereIn('lines.id', LineSearch::lineIds($terms)))
            ->when($status === 'activa', fn ($query) => $query->where(fn ($w) => $w
                ->where('lines.active', true)
                ->orWhereHas('pair', fn ($p) => $p->where('active', true))))
            ->when($status === 'inactiva', fn ($query) => $query
                ->where('lines.active', false)
                ->where(fn ($w) => $w->whereNull('lines.pair_id')
                    ->orWhereHas('pair', fn ($p) => $p->where('active', false))))
            ->when($stop, function ($query) use ($stop) {
                $match = fn ($s) => $s->where('stops.id', $stop);
                $query->where(fn ($w) => $w
                    ->whereHas('route.stops', $match)
                    ->orWhereHas('pair.route.stops', $match));
            })
            ->when($assigned === 'con', fn ($query) => $query->whereExists($assignedToday()))
            ->when($assigned === 'sin', fn ($query) => $query->whereNotExists($assignedToday()))
            ->when($sort === 'assigned_desc', fn ($query) => $query->orderByDesc('assigned_count'))
            ->orderBy('lines.name', $sort === 'name_desc' ? 'desc' : 'asc')
            ->orderBy('lines.id')
            ->with(LineView::relations());

        $lines = $query->paginate(self::PER_PAGE)->withQueryString();

        // Página fuera de rango: vuelve a la última válida.
        if ($lines->isEmpty() && $lines->currentPage() > 1) {
            return redirect()->route('lines.index', array_filter([
                'q' => $q ?: null, 'status' => $status ?: null, 'stop' => $stop,
                'assigned' => $assigned ?: null, 'sort' => $sort !== 'name_asc' ? $sort : null,
                'page' => $lines->lastPage() > 1 ? $lines->lastPage() : null,
            ]));
        }

        $lines->through(fn (Line $rep) => $this->card($rep));

        $availableStops = Stop::select('id', 'name', 'latitude', 'longitude')->orderBy('name')->get();

        return Inertia::render('Lines/Index', [
            'lines'          => $lines,
            'availableStops' => $availableStops,
            'routeToleranceM' => RouteCoverage::TOLERANCE_M,
            // Para avisar al instante en el formulario; el servidor sigue siendo la autoridad.
            'identifiers'    => $request->user()->canAny(['lines.create', 'lines.edit']) ? LineIdentifier::owners() : (object) [],
            'loose'          => $request->user()->can('lines.edit') ? $this->looseRows() : null,
            'filters'        => [
                'q' => $q, 'status' => $status, 'stop' => $stop ? (int) $stop : '',
                'assigned' => $assigned, 'sort' => $sort,
            ],
        ]);
    }

    public function store(StoreLineRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $names = $request->identifiers();

        DB::transaction(function () use ($request, $data, $names) {
            $this->lockIdentifiers($request);

            $rows = [];
            foreach (Line::DIRECTIONS as $direction) {
                $rows[$direction] = Line::create([
                    'name'      => $names[$direction],
                    'direction' => $direction,
                    'color'     => $data['color'] ?? '000',
                    'active'    => $data['active'] ?? true,
                ]);

                LineBuilder::saveDirection($rows[$direction], $data[$direction]['path'], $data[$direction]['stops'], $data[$direction]['segments'] ?? []);
            }

            // La FK exige crear primero ambas filas y luego enlazarlas.
            LinePairing::link($rows['ida'], $rows['vuelta']);
        });

        return redirect()
            ->back(fallback: route('lines.index'))
            ->with('success', 'Línea creada correctamente (ida y vuelta).');
    }

    /** Une una ida y una vuelta sin pareja (datos antiguos). */
    public function pair(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ida'    => ['required', 'integer', 'exists:lines,id'],
            'vuelta' => ['required', 'integer', 'exists:lines,id'],
        ], [
            'ida.required'    => 'Elige la ida.',
            'vuelta.required' => 'Elige la vuelta.',
            'ida.exists'      => 'La ida elegida no existe.',
            'vuelta.exists'   => 'La vuelta elegida no existe.',
        ]);

        $joined = LineUnifier::join(Line::findOrFail($data['ida']), Line::findOrFail($data['vuelta']));

        return redirect()
            ->back(fallback: route('lines.index'))
            ->with('success', $joined ? 'Líneas unificadas correctamente.' : 'Esas filas ya estaban unidas.');
    }

    public function update(UpdateLineRequest $request, Line $line): RedirectResponse
    {
        $data = $request->validated();
        $names = $request->identifiers();

        DB::transaction(function () use ($request, $data, $names, $line) {
            $this->lockIdentifiers($request);

            $line->refresh();
            $rows = collect([$line, $line->pair])->filter()->keyBy('direction');

            // Color y estado se aplican a las dos filas de la línea (a través de la pareja);
            // cada fila recibe el identificador de su sentido.
            $changes = collect($data)->only(['color', 'active'])->filter(fn ($v) => $v !== null)->all();
            $first = $rows->first();
            $fallbackColor = $first->color;
            $fallbackActive = $first->active;
            $rows->each(fn (Line $row) => $row->update(['name' => $names[$row->direction]] + $changes));

            foreach (Line::DIRECTIONS as $direction) {
                if (! isset($data[$direction]['path'])) {
                    continue;
                }

                $row = $rows[$direction] ?? null;

                if (! $row) {
                    // Línea heredada sin una de sus dos filas: se crea la que falta y se enlaza.
                    $row = Line::create([
                        'name'      => $names[$direction],
                        'direction' => $direction,
                        'color'     => $changes['color'] ?? $fallbackColor,
                        'active'    => $changes['active'] ?? $fallbackActive,
                    ]);
                    $rows[$direction] = $row;
                    LinePairing::link($first->fresh(), $row);
                }

                LineBuilder::saveDirection($row, $data[$direction]['path'], $data[$direction]['stops'], $data[$direction]['segments'] ?? []);
            }
        });

        return redirect()
            ->back(fallback: route('lines.index'))
            ->with('success', 'Línea actualizada correctamente.');
    }

    /** Desactiva la línea completa, ida y vuelta (no se borra: conserva historial de asignaciones). */
    public function destroy(Line $line): RedirectResponse
    {
        collect([$line, $line->pair])->filter()->each(fn (Line $row) => $row->update(['active' => false]));

        return redirect()
            ->back(fallback: route('lines.index'))
            ->with('success', 'Línea desactivada correctamente.');
    }

    /** Bloquea y vuelve a comprobar la regla 1:1: otra petición pudo escribir tras la validación. */
    private function lockIdentifiers(StoreLineRequest $request): void
    {
        LineIdentifier::lock();

        if ($errors = $request->takenErrors()) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @return array{ida: array, vuelta: array} filas sin pareja, por sentido */
    private function looseRows(): array
    {
        $rows = Line::whereNull('pair_id')->orderBy('name')->get(['id', 'name', 'direction']);
        $of = fn (string $d) => $rows->where('direction', $d)->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->values()->all();

        return ['ida' => $of('ida'), 'vuelta' => $of('vuelta')];
    }

    /** Tarjeta de una línea: los dos sentidos y los afiliados asignados hoy. */
    private function card(Line $rep): array
    {
        $assigned = (int) ($rep->assigned_count ?? 0);

        return [
            'id'         => $rep->id,
            'name'       => $rep->name,
            'label'      => $rep->label,
            'identifiers' => ['ida' => $rep->name, 'vuelta' => $rep->pair?->name ?? $rep->name],
            'color'      => $rep->color,
            'active'     => LineView::active($rep),
            'assigned'   => $assigned > 0 ? $assigned : null,   // null = sin asignaciones hoy ("—")
            'directions' => LineView::directions($rep),
        ];
    }
}
