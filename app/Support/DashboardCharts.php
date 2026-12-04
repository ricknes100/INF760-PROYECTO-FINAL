<?php

namespace App\Support;

use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Datos de los gráficos del dashboard. Los PERMISOS los decide DashboardController: aquí solo se calcula.
 * Portable (SQLite y PostgreSQL): se agrupa por la columna `date` y los meses/días se arman en PHP,
 * rellenando con 0 los periodos sin datos. "Hoy" es el de la app (America/La_Paz).
 */
class DashboardCharts
{
    public const COLLECTION_RANGES = [3, 6, 12];

    public const DAY_RANGES = [7, 14, 30];

    private ?array $membersByStatus = null;

    private ?array $usersByRole = null;

    /** Valor de la URL si está en la lista blanca; si no, el valor por defecto. */
    public static function range(mixed $value, array $allowed, int $default): int
    {
        return is_scalar($value) && in_array((string) $value, array_map('strval', $allowed), true) ? (int) $value : $default;
    }

    /** @return array{activo: int, inactivo: int, suspendido: int} */
    public function membersByStatus(): array
    {
        if ($this->membersByStatus === null) {
            $totals = Member::query()->groupBy('status')->selectRaw('status, COUNT(*) as total')->pluck('total', 'status');
            $this->membersByStatus = [
                'activo' => (int) ($totals['activo'] ?? 0),
                'inactivo' => (int) ($totals['inactivo'] ?? 0),
                'suspendido' => (int) ($totals['suspendido'] ?? 0),
            ];
        }

        return $this->membersByStatus;
    }

    /** @return array{active: int, inactive: int, by_role: array<string, int>} */
    public function usersByRole(): array
    {
        if ($this->usersByRole === null) {
            $byRole = DB::table('model_has_roles as mhr')
                ->join('roles', 'roles.id', '=', 'mhr.role_id')
                ->join('users', 'users.id', '=', 'mhr.model_id')
                ->where('mhr.model_type', User::class)
                ->where('users.active', true)
                ->groupBy('roles.name')
                ->selectRaw('roles.name as role, COUNT(*) as total')
                ->pluck('total', 'role');
            $byActive = User::query()->groupBy('active')->selectRaw('active, COUNT(*) as total')->get()
                ->mapWithKeys(fn ($r) => [(int) (bool) $r->active => (int) $r->total]);

            $this->usersByRole = [
                'active' => $byActive[1] ?? 0,
                'inactive' => $byActive[0] ?? 0,
                'by_role' => collect(['admin', 'manager', 'secretary', 'member'])
                    ->mapWithKeys(fn ($role) => [$role => (int) ($byRole[$role] ?? 0)])->all(),
            ];
        }

        return $this->usersByRole;
    }

    /** Monto y cantidad de movimientos por día, en los últimos $days días (incluido hoy). */
    public function paymentsDaily(int $days): array
    {
        $from = today()->subDays($days - 1);
        $rows = $this->transactionsByDay($from, today());

        return array_map(fn (string $date) => [
            'date' => $date,
            'amount' => round((float) ($rows[$date]['amount'] ?? 0), 2),
            'count' => (int) ($rows[$date]['count'] ?? 0),
        ], $this->days($from, today()));
    }

    /** Efectivo y transferencia por mes, en los últimos $months meses (incluido el actual). */
    public function collectionMonthly(int $months): array
    {
        $first = today()->startOfMonth()->subMonthsNoOverflow($months - 1);

        $totals = [];
        $rows = $this->between(PaymentTransaction::query()->toBase(), 'date', $first, today())
            ->groupBy('date', 'method')->selectRaw('date, method, SUM(amount) as total')->get();
        foreach ($rows as $row) {
            $month = substr((string) $row->date, 0, 7);
            $totals[$month][$row->method] = ($totals[$month][$row->method] ?? 0) + (float) $row->total;
        }

        return array_map(function (Carbon $month) use ($totals) {
            $key = $month->format('Y-m');

            return [
                'month' => $key,
                'from' => $month->toDateString(),
                'to' => $month->copy()->endOfMonth()->toDateString(),
                'efectivo' => round($totals[$key]['efectivo'] ?? 0, 2),
                'transferencia' => round($totals[$key]['transferencia'] ?? 0, 2),
            ];
        }, $this->months($first, $months));
    }

    /**
     * Mes actual frente al MISMO tramo (día 1 a hoy) del mes anterior, y monto diario del mes.
     * change_percent es null si el mes anterior no tuvo recaudación.
     */
    public function monthTrend(): array
    {
        $today = today();
        $start = $today->copy()->startOfMonth();
        $previousStart = $start->copy()->subMonthNoOverflow();
        $previousEnd = $previousStart->copy()->day(min($today->day, $previousStart->daysInMonth));
        $rows = $this->transactionsByDay($previousStart, $today);

        $sum = fn (Carbon $from, Carbon $to) => round(array_sum(array_map(
            fn (string $d) => (float) ($rows[$d]['amount'] ?? 0), $this->days($from, $to)
        )), 2);

        $current = $sum($start, $today);
        $previous = $sum($previousStart, $previousEnd);

        return [
            'current' => $current,
            'previous' => $previous,
            'change_percent' => $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : null,
            'daily' => array_map(fn (string $d) => ['date' => $d, 'total' => round((float) ($rows[$d]['amount'] ?? 0), 2)], $this->days($start, $today)),
        ];
    }

    /** Cobrado, pagado y saldo por concepto (misma fórmula que PaymentBalances), de mayor a menor cobrado. */
    public function chargeProgress(): array
    {
        return Payment::query()->toBase()
            ->join('charges', 'charges.id', '=', 'payments.charge_id')
            ->groupBy('charges.id', 'charges.name')
            ->selectRaw('charges.id, charges.name, SUM(payments.amount) as charged, SUM('.PaymentBalances::PAID_SQL.') as paid, SUM('.PaymentBalances::balanceSql().') as balance')
            ->orderByDesc('charged')->orderBy('charges.name')
            ->get()
            ->map(function ($r) {
                $charged = round((float) $r->charged, 2);
                $paid = round((float) $r->paid, 2);

                return [
                    'id' => (int) $r->id,
                    'label' => $r->name,
                    'charged' => $charged,
                    'paid' => $paid,
                    'balance' => round((float) $r->balance, 2),
                    'percent' => $charged > 0 ? round(min(100, $paid / $charged * 100), 1) : 0.0,
                ];
            })->all();
    }

    /** Asignaciones aprobadas por LÍNEA COMPLETA (ida + vuelta cuentan como una sola línea). */
    public function assignmentsByLine(int $days): array
    {
        $rep = "CASE WHEN l.direction = 'vuelta' AND l.pair_id IS NOT NULL THEN l.pair_id ELSE l.id END";

        $query = DB::table('line_member as lm')
            ->join('lines as l', 'l.id', '=', 'lm.line_id')
            ->join('lines as r', 'r.id', '=', DB::raw("($rep)"))
            ->leftJoin('lines as p', 'p.id', '=', 'r.pair_id')
            ->where('lm.status', 'aprobado');

        return $this->between($query, 'lm.date', today()->subDays($days - 1), today())
            ->groupBy('r.id', 'r.name', 'r.color', 'p.name')
            ->selectRaw('r.id, r.name, r.color, p.name as pair_name, COUNT(*) as total')
            ->get()
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'label' => LineIdentifier::label($r->name, $r->pair_name),
                'color' => $r->color,
                'total' => (int) $r->total,
            ])
            ->sortBy([['total', 'desc'], ['label', 'asc']])->values()->all();
    }

    /** Asignaciones aprobadas por día en los últimos 14 días. */
    public function assignmentsTrend(int $days = 14): array
    {
        $from = today()->subDays($days - 1);
        $totals = [];
        $query = DB::table('line_member')->where('status', 'aprobado');
        foreach ($this->between($query, 'date', $from, today())->groupBy('date')->selectRaw('date, COUNT(*) as total')->get() as $row) {
            $totals[substr((string) $row->date, 0, 10)] = (int) $row->total;
        }

        return array_map(fn (string $d) => ['date' => $d, 'total' => $totals[$d] ?? 0], $this->days($from, today()));
    }

    /** Pagos de UN afiliado por mes (12 meses). */
    public function memberPaymentsMonthly(Member $member, int $months = 12): array
    {
        $first = today()->startOfMonth()->subMonthsNoOverflow($months - 1);

        $query = DB::table('payment_transactions as pt')
            ->join('payments', 'payments.id', '=', 'pt.payment_id')
            ->where('payments.member_id', $member->id);

        $totals = [];
        foreach ($this->between($query, 'pt.date', $first, today())->groupBy('pt.date')->selectRaw('pt.date as date, SUM(pt.amount) as total')->get() as $row) {
            $month = substr((string) $row->date, 0, 7);
            $totals[$month] = ($totals[$month] ?? 0) + (float) $row->total;
        }

        return array_map(
            fn (Carbon $m) => ['month' => $m->format('Y-m'), 'total' => round($totals[$m->format('Y-m')] ?? 0, 2)],
            $this->months($first, $months)
        );
    }

    /** @return array<string, array{amount: float, count: int}> movimientos agrupados por fecha */
    private function transactionsByDay(Carbon $from, Carbon $to): array
    {
        $rows = $this->between(PaymentTransaction::query()->toBase(), 'date', $from, $to)
            ->groupBy('date')->selectRaw('date, SUM(amount) as amount, COUNT(*) as total')->get();

        $days = [];
        foreach ($rows as $row) {
            $day = substr((string) $row->date, 0, 10);
            $days[$day] = [
                'amount' => ($days[$day]['amount'] ?? 0) + (float) $row->amount,
                'count' => ($days[$day]['count'] ?? 0) + (int) $row->total,
            ];
        }

        return $days;
    }

    /** Rango inclusivo que sirve tanto si la columna guarda "AAAA-MM-DD" como con hora 00:00:00. */
    private function between($query, string $column, Carbon $from, Carbon $to)
    {
        return $query->where($column, '>=', $from->toDateString())
            ->where($column, '<', $to->copy()->addDay()->toDateString());
    }

    /** @return string[] */
    private function days(Carbon $from, Carbon $to): array
    {
        $days = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $days[] = $d->toDateString();
        }

        return $days;
    }

    /** @return Carbon[] */
    private function months(Carbon $first, int $count): array
    {
        return array_map(fn (int $i) => $first->copy()->addMonthsNoOverflow($i), range(0, $count - 1));
    }
}
