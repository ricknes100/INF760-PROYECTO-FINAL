<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Support\AccountStatement;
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

    public function line(Request $request): Response
    {
        $member = $this->currentMember($request);

        // Asignación de hoy (la genera el comando diario assignments:generate).
        $line = $member?->lines()
            ->wherePivot('status', 'aprobado')
            ->wherePivot('date', now()->toDateString())
            ->with(['route.stops' => fn ($q) => $q->orderBy('route_stop.stop_order')])
            ->first();

        return Inertia::render('Portal/Line', [
            'line' => $line,
            'today' => now()->toDateString(),
        ]);
    }

    private function currentMember(Request $request): ?Member
    {
        return $request->user()->member;
    }
}
