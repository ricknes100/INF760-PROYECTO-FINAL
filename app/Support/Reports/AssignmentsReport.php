<?php

namespace App\Support\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Informe de asignaciones por rango de fechas. Solo cuenta las APROBADAS; cada asignación es
 * una línea completa (se agrupa por nombre de línea, aunque haya historial en una fila "vuelta").
 */
class AssignmentsReport
{
    /** @param array{date_from?: ?string, date_to?: ?string, line?: ?string} $filters */
    public function __construct(private array $filters)
    {
    }

    /** Rango por defecto: del primer día del mes a hoy (hora de la app). */
    public function from(): string
    {
        return $this->filters['date_from'] ?? today()->startOfMonth()->toDateString();
    }

    public function to(): string
    {
        return $this->filters['date_to'] ?? today()->toDateString();
    }

    public function query(): Builder
    {
        return DB::table('line_member as lm')
            ->join('lines as l', 'l.id', '=', 'lm.line_id')
            ->join('members as m', 'm.id', '=', 'lm.member_id')
            ->join('people as p', 'p.ci', '=', 'm.person_id')
            ->where('lm.status', 'aprobado')
            ->whereBetween('lm.date', [$this->from(), $this->to()])
            ->when($this->filters['line'] ?? null, fn ($q, $v) => $q->where('l.name', $v));
    }

    /** @return array<int, array{name: string, color: string, total: int}> */
    public function byLine(): array
    {
        // Una línea = su pareja ida/vuelta: se agrupa por la fila representante (la ida).
        $rep = "CASE WHEN l.direction = 'vuelta' AND l.pair_id IS NOT NULL THEN l.pair_id ELSE l.id END";

        return $this->query()->groupByRaw($rep)->orderByRaw('MIN(l.name)')
            ->selectRaw('MIN(l.name) as name, MIN(l.color) as color, COUNT(*) as total')
            ->get()->map(fn ($r) => ['name' => $r->name, 'color' => $r->color, 'total' => (int) $r->total])->all();
    }

    /** @return array<int, array{date: string, total: int}> */
    public function byDay(): array
    {
        return $this->query()->groupBy('lm.date')->orderBy('lm.date')
            ->selectRaw('lm.date, COUNT(*) as total')
            ->get()->map(fn ($r) => ['date' => substr((string) $r->date, 0, 10), 'total' => (int) $r->total])->all();
    }

    /** @return array{assignments: int, members: int, days: int} */
    public function totals(): array
    {
        $r = $this->query()->selectRaw('COUNT(*) as a, COUNT(DISTINCT lm.member_id) as m, COUNT(DISTINCT lm.date) as d')->first();

        return ['assignments' => (int) $r->a, 'members' => (int) $r->m, 'days' => (int) $r->d];
    }

    public function rowsQuery(): Builder
    {
        return $this->query()
            ->select(['lm.id', 'lm.date', 'p.ci', 'p.name', 'p.first_surname', 'p.second_surname', 'l.name as line'])
            ->orderByDesc('lm.date')->orderBy('p.first_surname')->orderBy('p.second_surname')->orderBy('p.name')
            ->orderBy('lm.id');
    }

    public function paginate(int $perPage = 20)
    {
        return $this->rowsQuery()->paginate($perPage)->withQueryString()->through(fn ($r) => $this->row($r));
    }

    public function lazyRows(): LazyCollection
    {
        return $this->rowsQuery()->lazy(1000)->map(fn ($r) => $this->row($r));
    }

    private function row($r): array
    {
        return [
            'id' => $r->id,
            'date' => substr((string) $r->date, 0, 10),
            'ci' => $r->ci,
            'member' => trim("{$r->first_surname} {$r->second_surname} {$r->name}"),
            'line' => $r->line,
        ];
    }
}
