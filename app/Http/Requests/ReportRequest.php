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
            'tab' => ['nullable', Rule::in(['payments', 'members', 'assignments'])],
            'charge_id' => ['nullable', 'integer', 'exists:charges,id'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'method' => ['nullable', Rule::in(['efectivo', 'transferencia'])],
            'status' => ['nullable', Rule::in(['pendiente', 'realizado'])],
            'member_status' => ['nullable', Rule::in(['activo', 'inactivo', 'suspendido', 'todos'])],
            'line' => ['nullable', 'string', 'max:255'],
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

    /** Filtros validados, sin valores vacíos. */
    public function filters(): array
    {
        return array_filter($this->validated(), fn ($v) => $v !== null && $v !== '');
    }
}
