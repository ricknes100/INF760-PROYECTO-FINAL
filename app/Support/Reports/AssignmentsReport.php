<?php

namespace App\Support\Reports;

use App\Support\LineIdentifier;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Informe de asignaciones por rango de fechas. Solo cuenta las APROBADAS; cada asignación es
 * una línea completa (se agrupa por la pareja, aunque haya historial en una fila "vuelta").
 */
class AssignmentsReport
{
    private ?array $labels = null;

    /** @param array{date_from?: ?string, date_to?: ?string, line?: ?string} $filters */
    public function __construct(private array $filters)
    {
    }

    /**
     * Rango efectivo (hora de la app), nunca invertido. Sin "desde": el primer día del mes de
     * "hasta" (o del mes actual). Sin "hasta": hoy, o "desde" si es una fecha futura.
     */
    public function from(): string
    {
        return $this->filters['date_from']
            ?? Carbon::parse($this->filters['date_to'] ?? today()->toDateString())->startOfMonth()->toDateString();
    }

    public function to(): string
    {
        return $this->filters['date_to'] ?? max(today()->toDateString(), $this->from());
    }

    public function query(): Builder
    {
        return DB::table('line_member as lm')
            ->join('lines as l', 'l.id', '=', 'lm.line_id')
            ->join('members as m', 'm.id', '=', 'lm.member_id')
            ->join('people as p', 'p.ci', '=', 'm.person_id')
            ->where('lm.status', 'aprobado')
            ->whereBetween('lm.date', [$this->from(), $this->to()])
            // Filtro por línea completa: la fila elegida o su pareja.
            ->when($this->filters['line'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('l.id', $v)->orWhere('l.pair_id', $v)));
    }

    /** @return array<int, array{id: int, label: string, color: string, total: int}> */
    public function byLine(): array
    {
        // Una línea = su pareja ida/vuelta: se agrupa por la fila representante (la ida).
        $rep = "CASE WHEN l.direction = 'vuelta' AND l.pair_id IS NOT NULL THEN l.pair_id ELSE l.id END";

        return $this->query()->groupByRaw($rep)
            ->selectRaw("$rep as rep_id, MIN(l.color) as color, COUNT(*) as total")
            ->get()
            ->map(fn ($r) => ['id' => (int) $r->rep_id, 'label' => $this->label($r->rep_id), 'color' => $r->color, 'total' => (int) $r->total])
            ->sortBy('label')->values()->all();
    }

    private function label(int|string $lineId): string
    {
        $this->labels ??= LineIdentifier::labels();

        return $this->labels[(int) $lineId] ?? '';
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
            ->select(['lm.id', 'lm.date', 'p.ci', 'p.name', 'p.first_surname', 'p.second_surname', 'lm.line_id'])
            ->orderByDesc('lm.date')->orderBy('p.first_surname')->orderBy('p.second_surname')->orderBy('p.name')
            ->orderBy('lm.id');
    }

    public function paginate(int $perPage = 20)
    {
        return $this->rowsQuery()->paginate($perPage)->through(fn ($r) => $this->row($r));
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
            'line' => $this->label($r->line_id),
        ];
    }
}
