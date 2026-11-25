<?php

namespace App\Http\Controllers;

use App\Models\Member;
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

        $payments = $member
            ? $member->payments()->with('charge:id,name,description')->latest('id')->get()
            : collect();

        return Inertia::render('Portal/Account', [
            'payments' => $payments,
            'totalPending' => (float) $payments->where('status', 'pendiente')->sum('amount'),
            'totalPaid' => (float) $payments->where('status', 'realizado')->sum('amount'),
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
