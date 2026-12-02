<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AssignmentGeneration;
use App\Models\Line;
use App\Models\Member;
use App\Support\AssignmentGenerator;
use App\Support\AssignmentSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AssignmentController extends Controller
{
    /**
     * Asignación de un día (hoy por defecto): una fila por afiliado con su línea completa,
     * filtros, conteo por línea, afiliados sin línea (con el motivo) e historial por día.
     */
    public function index(Request $request, AssignmentGenerator $generator): Response
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'line' => ['nullable', 'string', 'max:255'],
        ]);

        $date = $filters['date'] ?? today()->toDateString();
        $search = trim($filters['search'] ?? '');
        $lineFilter = $filters['line'] ?? '';

        // Respaldo del scheduler: si hoy no hay ninguna asignación aprobada, se genera.
        $generator->ensureToday();

        $all = Assignment::with(['line:id,name,color,direction,pair_id', 'member.person', 'member.vehicles'])
            ->where('date', $date)
            ->where('status', 'aprobado')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'member_id' => $a->member_id,
                'member' => $a->member?->person?->full_name,
                'ci' => $a->member?->person_id,
                'plate' => $this->plate($a->member),
                'line' => ['id' => $a->line?->representative()->id, 'name' => $a->line?->name, 'color' => $a->line?->color],
            ])
            ->sortBy(fn ($row) => $this->normalize((string) $row['member']))
            ->values();

        // Conteo por línea sobre todo el día (no depende de los filtros).
        $perLine = $all->groupBy(fn ($row) => $row['line']['id'])   // una línea = su pareja ida/vuelta
            ->map(fn ($rows) => ['name' => $rows->first()['line']['name'], 'color' => $rows->first()['line']['color'], 'total' => $rows->count()])
            ->sortBy('name')->values();

        $tokens = preg_split('/\s+/', $this->normalize($search), -1, PREG_SPLIT_NO_EMPTY);
        $assignments = $all
            ->when($lineFilter !== '', fn ($c) => $c->filter(fn ($row) => $row['line']['name'] === $lineFilter))
            ->when($tokens, fn ($c) => $c->filter(function ($row) use ($tokens) {
                $haystack = $this->normalize($row['member'].' '.$row['ci']);
                foreach ($tokens as $token) {
                    if (! str_contains($haystack, $token)) {
                        return false;
                    }
                }

                return true;
            }))
            ->values();

        $hasDay = $all->isNotEmpty();

        $history = DB::table('line_member')
            ->where('status', 'aprobado')
            ->groupBy('date')
            ->orderByDesc('date')
            ->selectRaw('date, count(*) as total')
            ->paginate(10)
            ->withQueryString();

        $generations = AssignmentGeneration::with('user:id,name')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn ($g) => [
                'id' => $g->id,
                'date' => $g->date->toDateString(),
                'type' => $g->type,
                'assigned_count' => $g->assigned_count,
                'user' => $g->user?->name,
                'created_at' => $g->created_at->format('Y-m-d H:i'),
            ]);

        $time = AssignmentSchedule::time();
        $todayHasAssignments = Assignment::where('date', today()->toDateString())->where('status', 'aprobado')->exists();
        $last = $generations->first();

        return Inertia::render('Assignments/Index', [
            'date' => $date,
            'filters' => ['search' => $search, 'line' => $lineFilter],
            'assignments' => $assignments,
            'totalAssigned' => $all->count(),
            'perLine' => $perLine,
            'unassigned' => $hasDay ? $this->unassigned($all->pluck('member_id')->all()) : [],
            'hasDay' => $hasDay,
            'history' => $history,
            'generations' => $generations,
            'lines' => Line::representatives()->orderBy('name')->pluck('name')->values(),
            'schedule' => [
                'time' => $time,
                'timezone' => config('app.timezone'),
                'last' => $last,
                // Ya pasó la hora programada y aun así no hay asignación de hoy.
                'warning' => ! $todayHasAssignments && now()->format('H:i') >= $time,
            ],
        ]);
    }

    /** Solo admin: cancela y vuelve a generar la asignación de un día. */
    public function regenerate(Request $request, AssignmentGenerator $generator): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        $result = $generator->regenerate(Carbon::createFromFormat('!Y-m-d', $data['date']), $request->user());

        if (! $result['created']) {
            return back()->withErrors(['date' => 'No hay líneas activas ni afiliados activos con vehículo disponible para generar la asignación.']);
        }

        return redirect()->route('assignments.index', ['date' => $data['date']])
            ->with('success', "Asignación del {$data['date']} regenerada ({$result['count']} afiliados).");
    }

    /** Afiliados sin línea ese día y el motivo (según su estado actual). */
    private function unassigned(array $assignedMemberIds): array
    {
        return Member::with(['person', 'vehicles'])
            ->whereNotIn('id', $assignedMemberIds)
            ->get()
            ->map(function (Member $m) {
                $reason = match (true) {
                    $m->status === 'inactivo' => 'Inactivo',
                    $m->status === 'suspendido' => 'Suspendido',
                    $m->vehicles->isEmpty() => 'Sin vehículo',
                    $m->vehicles->where('available', true)->isEmpty() => 'Sin vehículo disponible',
                    default => 'Sin asignar (no estaba habilitado al generar)',
                };

                return ['id' => $m->id, 'member' => $m->person?->full_name, 'ci' => $m->person_id, 'reason' => $reason];
            })
            ->sortBy(fn ($row) => $this->normalize((string) $row['member']))
            ->values()
            ->all();
    }

    /** Placa del vehículo disponible del afiliado (o la del primero registrado). */
    private function plate(?Member $member): ?string
    {
        $vehicles = $member?->vehicles ?? collect();

        return ($vehicles->firstWhere('available', true) ?? $vehicles->first())?->plate;
    }

    private function normalize(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
}
