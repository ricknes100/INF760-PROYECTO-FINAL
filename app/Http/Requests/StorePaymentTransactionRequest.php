<?php

namespace App\Http\Requests;

use App\Models\PaymentTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentTransactionRequest extends FormRequest
{
    /** El permiso (payments.create) lo exige el middleware de la ruta. */
    public function authorize(): bool
    {
        return true;
    }

    /** Que el monto sea igual al del pago se comprueba en el controlador, con la fila bloqueada. */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'method' => ['required', Rule::in(PaymentTransaction::METHODS)],
            'reference' => ['nullable', 'string', 'max:50', 'required_if:method,transferencia'],
            'date' => ['required', 'date', 'before_or_equal:today'],
            'observation' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Ingresa el monto.',
            'amount.numeric' => 'El monto debe ser un número.',
            'amount.gt' => 'El monto debe ser mayor que 0.',
            'amount.decimal' => 'El monto admite hasta 2 decimales.',
            'method.required' => 'Selecciona el método de pago.',
            'method.in' => 'El método de pago debe ser efectivo o transferencia.',
            'reference.required_if' => 'El número de comprobante es obligatorio en una transferencia.',
            'reference.max' => 'El comprobante no debe superar los 50 caracteres.',
            'date.required' => 'Ingresa la fecha del pago.',
            'date.date' => 'La fecha no es válida.',
            'date.before_or_equal' => 'La fecha del pago no puede ser futura.',
            'observation.max' => 'La observación no debe superar los 100 caracteres.',
        ];
    }
}
