<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Member;
use App\Support\AccountStatement;
use App\Support\AssignmentGenerator;
use App\Support\LineView;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Portal del afiliado: cada usuario solo ve los datos de SU propio registro
 * de afiliado (se resuelve desde el usuario autenticado, nunca desde la URL).
 */
class MemberPortalController extends Controller
{
    public function account(Request $request): Response
    {
        $member = $this->currentMember($request);

        // Totales desde lo realmente pagado (suma de movimientos) y el saldo.
        $statement = $member
            ? AccountStatement::for($member)
            : ['items' => [], 'receipts' => [], 'totals' => ['charged' => 0, 'paid' => 0, 'balance' => 0]];

        return Inertia::render('Portal/Account', [
            'items' => array_reverse($statement['items']),
            'receipts' => array_reverse($statement['receipts']),
            'totals' => $statement['totals'],
        ]);
    }

    /**
     * "Mi línea de hoy": la línea completa (ida y vuelta) asignada hoy al afiliado autenticado
     * e historial paginado de sus asignaciones pasadas. El afiliado sale SIEMPRE del usuario
     * autenticado, nunca de la URL.
     */
    public function line(Request $request, AssignmentGenerator $generator): Response
    {
        $member = $this->currentMember($request);
        $today = today()->toDateString();

        if ($member === null) {
            return Inertia::render('Portal/Line', [
                'hasMember' => false, 'line' => null, 'today' => $today, 'history' => null,
            ]);
        }

        // Respaldo del scheduler: si hoy no hay asignación en absoluto, se genera (idempotente).
        $generator->ensureToday();

        $assignment = Assignment::where('member_id', $member->id)
            ->where('date', $today)->where('status', 'aprobado')
            ->with(['line:id,name,color,direction,pair_id', 'line.pair:id,name,direction,pair_id'])
            ->first();

        $line = null;
        if ($assignment?->line) {
            // Los dos sentidos de la línea: la fila guardada es la "ida"; su pareja sale de pair_id.
            $rep = LineView::load($assignment->line);
            $line = [
                'id' => $rep->id,
                'label' => $rep->label,
                'color' => $rep->color,
                'active' => LineView::active($rep),
                'directions' => LineView::directions($rep),
            ];
        }

        $history = Assignment::where('member_id', $member->id)
            ->where('status', 'aprobado')
            ->where('date', '<', $today)
            ->with(['line:id,name,color,direction,pair_id', 'line.pair:id,name,direction,pair_id'])
            ->orderByDesc('date')
            ->paginate(10)
            ->withQueryString()
            ->through(fn ($a) => [
                'id' => $a->id,
                'date' => $a->date->toDateString(),
                'line' => ['label' => $a->line?->label, 'color' => $a->line?->color],
            ]);

        return Inertia::render('Portal/Line', [
            'hasMember' => true,
            'line' => $line,
            'today' => $today,
            'history' => $history,
        ]);
    }

    private function currentMember(Request $request): ?Member
    {
        return $request->user()->member;
    }
}
