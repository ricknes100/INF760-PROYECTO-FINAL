<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentTransactionRequest;
use App\Models\Payment;
use App\Support\ReceiptNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentTransactionController extends Controller
{
    /** Movimientos de un pago (con quién los registró). */
    public function index(Payment $payment): JsonResponse
    {
        return response()->json(
            $payment->transactions()->with('registeredBy:id,name')->latest('id')->get()
                ->map(fn ($t) => [
                    'id' => $t->id,
                    'receipt_number' => $t->receipt_number,
                    'amount' => $t->amount,
                    'method' => $t->method,
                    'reference' => $t->reference,
                    'date' => $t->date->toDateString(),
                    'observation' => $t->observation,
                    'registered_by_name' => $t->registeredBy?->name,
                ])
        );
    }

    /**
     * Registra el cobro completo de un pago. No hay pagos parciales: el monto debe ser
     * igual al del pago. La fila se bloquea para que un doble clic no registre dos veces.
     */
    public function store(StorePaymentTransactionRequest $request, Payment $payment): JsonResponse
    {
        $data = $request->validated();

        $payment = DB::transaction(function () use ($request, $payment, $data) {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->status === 'realizado' || $locked->transactions()->exists()) {
                throw ValidationException::withMessages(['amount' => 'Este pago ya fue registrado.']);
            }

            if (bccomp((string) $data['amount'], (string) $locked->amount, 2) !== 0) {
                throw ValidationException::withMessages([
                    'amount' => 'El monto debe ser igual al monto del pago (Bs. '.number_format((float) $locked->amount, 2, '.', '').').',
                ]);
            }

            $locked->transactions()->create([
                'receipt_number' => ReceiptNumber::next($data['date']),
                'amount' => $data['amount'],
                'method' => $data['method'],
                'reference' => $data['method'] === 'transferencia' ? $data['reference'] : null,
                'date' => $data['date'],
                'observation' => $data['observation'] ?? null,
                'registered_by' => $request->user()->id,
            ]);

            // Estado, método y fecha del pago, en la misma transacción.
            $locked->update([
                'status' => 'realizado',
                'payment_method' => $data['method'],
                'date' => $data['date'],
            ]);

            return $locked;
        });

        return response()->json([
            'message' => 'Pago registrado correctamente.',
            'payment' => $payment->fresh(['member.person'])->loadSum('transactions as paid_amount', 'amount'),
        ]);
    }
}
