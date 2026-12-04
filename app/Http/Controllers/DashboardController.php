<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Minute;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Support\AccountStatement;
use App\Support\DashboardCharts;
use App\Support\PaymentBalances;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboard por rol. REGLA: cada bloque se calcula y se envía SOLO si el usuario tiene el permiso
 * correspondiente; nunca viajan en las props datos que su rol no puede ver.
 *
 *   members           members.view       (admin: + inactivos y suspendidos, con users.view)
 *   pending_charges   payments.create    (secretario y admin)
 *   payments_today    payments.create
 *   month_collection  reports.view       (solo gerente)
 *   delinquency       reports.view
 *   assignments_today assignments.view
 *   minutes_recent    minutes.view
 *   users             users.view
 *   shortcuts         reports.view
 *   account / my_line / my_receipts: account.view / assignment.view, y solo si el usuario ES un afiliado.
 *
 * La prop diferida `charts` sigue la misma regla (cada clave existe solo con su permiso):
 *   members_by_status    members.view + users.view
 *   payments_daily       payments.create
 *   charge_progress      payments.create o reports.view (el id del cobro, para enlazar)
 *   month_trend          reports.view
 *   collection_monthly   reports.view
 *   assignments_by_line  assignments.view
 *   assignments_trend    assignments.view
 *   users_by_role        users.view
 *   my_payments_monthly  account.view y ser afiliado
 */
class DashboardController extends Controller
{
    public function index(Request $request, DashboardCharts $data): Response
    {
        $user = $request->user();
        $today = today();
        $ranges = [
            'collection' => DashboardCharts::range($request->query('range_collection'), DashboardCharts::COLLECTION_RANGES, 6),
            'days' => DashboardCharts::range($request->query('range_days'), DashboardCharts::DAY_RANGES, 14),
        ];

        return Inertia::render('Dashboard', [
            'blocks' => fn () => $this->blocks($user, $today, $data),
            'today' => $today->toDateString(),
            'ranges' => $ranges,
            // Diferida: las tarjetas se pintan primero y los gráficos llegan después.
            'charts' => Inertia::defer(fn () => $this->charts($user, $ranges, $data)),
        ]);
    }

    private function charts(User $user, array $ranges, DashboardCharts $data): array
    {
        $charts = [];

        if ($user->can('members.view') && $user->can('users.view')) {
            $charts['members_by_status'] = $data->membersByStatus();
        }

        if ($user->can('payments.create')) {
            $charts['payments_daily'] = $data->paymentsDaily($ranges['days']);
        }

        if ($user->can('payments.create') || $user->can('reports.view')) {
            $charts['charge_progress'] = $data->chargeProgress();
        }

        if ($user->can('reports.view')) {
            $charts['month_trend'] = $data->monthTrend();
            $charts['collection_monthly'] = $data->collectionMonthly($ranges['collection']);
        }

        if ($user->can('assignments.view')) {
            $charts['assignments_by_line'] = $data->assignmentsByLine($ranges['days']);
            $charts['assignments_trend'] = $data->assignmentsTrend();
        }

        if ($user->can('users.view')) {
            $users = $data->usersByRole();
            $charts['users_by_role'] = ['by_role' => $users['by_role'], 'inactive' => $users['inactive']];
        }

        if ($user->can('account.view') && $user->member) {
            $charts['my_payments_monthly'] = $data->memberPaymentsMonthly($user->member);
        }

        return $charts;
    }

    private function blocks(User $user, Carbon $today, DashboardCharts $data): array
    {
        $blocks = [];

        if ($user->can('members.view')) {
            $status = $data->membersByStatus();
            $blocks['members'] = ['active' => $status['activo']];

            if ($user->can('users.view')) {
                $blocks['members'] += ['inactive' => $status['inactivo'], 'suspended' => $status['suspendido']];
            }
        }

        if ($user->can('payments.create')) {
            // Cobros con saldo pendiente (misma fórmula de saldo que el estado de cuenta).
            $pending = PaymentBalances::totals(Payment::query()->whereRaw(PaymentBalances::balanceSql().' > 0'));
            $blocks['pending_charges'] = ['count' => $pending['count'], 'amount' => $pending['balance']];

            $todayRows = PaymentTransaction::where('date', $today->toDateString());
            $blocks['payments_today'] = [
                'count' => (clone $todayRows)->count(),
                'amount' => round((float) (clone $todayRows)->sum('amount'), 2),
            ];
        }

        if ($user->can('reports.view')) {
            $month = PaymentTransaction::whereBetween('date', [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()]);
            $blocks['month_collection'] = [
                'amount' => round((float) (clone $month)->sum('amount'), 2),
                'count' => (clone $month)->count(),
            ];

            // Morosidad: solo cifras (nunca una lista de morosos).
            $all = PaymentBalances::totals(Payment::query());
            $withBalance = Payment::query()->whereRaw(PaymentBalances::balanceSql().' > 0');
            $blocks['delinquency'] = [
                'balance' => $all['balance'],
                'charged' => $all['charged'],
                'percent' => $all['charged'] > 0 ? round($all['balance'] / $all['charged'] * 100, 1) : 0.0,
                'members' => (clone $withBalance)->distinct()->count('payments.member_id'),
            ];
        }

        if ($user->can('assignments.view')) {
            $blocks['assignments_today'] = [
                'count' => Assignment::where('date', $today->toDateString())->where('status', 'aprobado')->count(),
                'date' => $today->toDateString(),
            ];
        }

        if ($user->can('minutes.view')) {
            // Solo lo necesario para listar: nunca la ruta del archivo.
            $blocks['minutes_recent'] = Minute::orderByDesc('date')->orderByDesc('id')->limit(5)
                ->get(['id', 'date', 'type', 'title'])
                ->map(fn (Minute $m) => ['id' => $m->id, 'date' => $m->date->toDateString(), 'type_label' => $m->type_label, 'title' => $m->title])
                ->all();
        }

        if ($user->can('users.view')) {
            $blocks['users'] = $data->usersByRole();
        }

        if ($user->can('reports.view')) {
            $blocks['shortcuts'] = [
                ['label' => 'Informe de pagos', 'tab' => 'payments'],
                ['label' => 'Informe de afiliados', 'tab' => 'members'],
                ['label' => 'Informe de asignaciones', 'tab' => 'assignments'],
            ];
        }

        // Bloques del afiliado: SOLO lo suyo, resuelto desde el usuario autenticado.
        $member = $user->member;
        if ($member) {
            if ($user->can('account.view')) {
                $statement = AccountStatement::for($member);
                $blocks['account'] = $statement['totals'];
                $blocks['my_receipts'] = array_map(
                    fn ($r) => ['id' => $r['id'], 'receipt_number' => $r['receipt_number'], 'date' => $r['date'], 'concept' => $r['concept'], 'amount' => $r['amount']],
                    array_slice(array_reverse($statement['receipts']), 0, 5)
                );
            }

            if ($user->can('assignment.view')) {
                $line = Assignment::where('member_id', $member->id)
                    ->where('date', $today->toDateString())->where('status', 'aprobado')
                    ->with('line:id,name,color,direction,pair_id')->first()?->line;

                $blocks['my_line'] = $line ? ['label' => $line->label, 'color' => $line->color] : null;
            }
        }

        return $blocks;
    }
}
