<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filtros (opcionales) de los informes y sus exportaciones. */
class ReportRequest extends FormRequest
{
    /** El permiso reports.view lo exige el middleware de la ruta y se repite en el controlador. */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // "bail" y "string": un valor en forma de arreglo (?status[]=x) es un error de validación, no un 500.
            'tab' => ['bail', 'nullable', 'string', Rule::in(['payments', 'members', 'assignments'])],
            'charge_id' => ['bail', 'nullable', 'integer', 'exists:charges,id'],
            'date_from' => ['bail', 'nullable', 'string', 'date_format:Y-m-d'],
            // Solo se comparan si "desde" es un texto: con un arreglo, after_or_equal lanza un TypeError.
            'date_to' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', ...(is_string($this->query('date_from')) ? ['after_or_equal:date_from'] : [])],
            'method' => ['bail', 'nullable', 'string', Rule::in(['efectivo', 'transferencia'])],
            'status' => ['bail', 'nullable', 'string', Rule::in(['pendiente', 'realizado'])],
            'member_status' => ['bail', 'nullable', 'string', Rule::in(['activo', 'inactivo', 'suspendido', 'todos'])],
            'line' => ['bail', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'tab.in' => 'El informe solicitado no existe.',
            'charge_id.exists' => 'El cobro seleccionado no existe.',
            'charge_id.integer' => 'El cobro seleccionado no es válido.',
            'date_from.date_format' => 'La fecha "desde" no es válida.',
            'date_to.date_format' => 'La fecha "hasta" no es válida.',
            'date_to.after_or_equal' => 'La fecha "hasta" no puede ser anterior a la fecha "desde".',
            'method.in' => 'El método debe ser efectivo o transferencia.',
            'status.in' => 'El estado debe ser pendiente o realizado.',
            'member_status.in' => 'El estado del afiliado no es válido.',
        ];
    }

    /** Filtros validados, sin valores vacíos. Los pendientes no tienen método de pago: se ignora. */
    public function filters(): array
    {
        $filters = array_filter($this->validated(), fn ($v) => $v !== null && $v !== '');

        if (($filters['status'] ?? null) === 'pendiente') {
            unset($filters['method']);
        }

        return $filters;
    }
}
