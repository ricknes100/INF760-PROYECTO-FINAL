<?php

namespace App\Http\Controllers;

use App\Models\PaymentTransaction;
use App\Support\ReceiptData;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReceiptController extends Controller
{
    /** Recibo en PDF: payments.view (secretario y admin) o ser el afiliado dueño del movimiento (nunca solo por el ID). */
    public function show(Request $request, PaymentTransaction $transaction): Response
    {
        abort_unless($transaction->receiptViewableBy($request->user()), 403);

        return Pdf::loadView('pdf.receipt', ['r' => ReceiptData::for($transaction)])
            ->setPaper('a5', 'landscape')
            ->stream($transaction->receipt_number.'.pdf')
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff');
    }
}
