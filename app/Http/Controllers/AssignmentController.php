<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AssignmentGeneration;
use App\Support\AssignmentGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AssignmentController extends Controller
{
    /** Asignación de un día (hoy por defecto) e historial por día. */
    public function index(Request $request): Response
    {
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $data['date'] ?? today()->toDateString();

        $assignments = Assignment::with(['line:id,name,direction,color', 'member.person'])
            ->where('date', $date)
            ->where('status', 'aprobado')
            ->get()
            ->sortBy(fn ($a) => $a->member?->person?->full_name)
            ->values()
            ->map(fn ($a) => [
                'id' => $a->id,
                'member' => $a->member?->person?->full_name,
                'line' => $a->line,
            ]);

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
                'created_at' => $g->created_at->toDateTimeString(),
            ]);

        return Inertia::render('Assignments/Index', [
            'date' => $date,
            'assignments' => $assignments,
            'history' => $history,
            'generations' => $generations,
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
}
