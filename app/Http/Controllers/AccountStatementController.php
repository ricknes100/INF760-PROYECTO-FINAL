<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Support\AccountStatement;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AccountStatementController extends Controller
{
    /** Secretario y admin (payments.view, lo exige la ruta): estado de cuenta de cualquier afiliado. */
    public function member(Member $member): Response
    {
        return $this->pdf($member);
    }

    /** Afiliado: SU estado de cuenta, resuelto desde el usuario autenticado (sin ID en la URL). */
    public function mine(Request $request): Response
    {
        $member = $request->user()->member;
        abort_if($member === null, 404);

        return $this->pdf($member);
    }

    private function pdf(Member $member): Response
    {
        $data = AccountStatement::for($member);

        return Pdf::loadView('pdf.statement', [
            's' => $data,
            'union' => config('sindicato.name'),
            'city' => config('sindicato.city'),
            'today' => now()->format('d/m/Y'),
        ])->download('estado-de-cuenta-'.$member->person_id.'.pdf')
            ->header('Cache-Control', 'private, no-store');
    }
}
