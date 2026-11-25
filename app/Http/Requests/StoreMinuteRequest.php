<?php

namespace App\Http\Requests;

use App\Models\Minute;
use App\Support\MinuteFiles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMinuteRequest extends FormRequest
{
    /** El permiso (minutes.create) lo exige el middleware de la ruta y se repite en el controlador. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        MinuteFiles::failIfUploadRejected($this->file('file'));
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'type' => ['required', Rule::in(Minute::TYPES)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'file' => MinuteFiles::rules(required: true),
        ];
    }

    public function messages(): array
    {
        return MinuteFiles::messages() + [
            'date.required' => 'Ingresa la fecha del acta.',
            'date.date_format' => 'La fecha no es válida.',
            'date.before_or_equal' => 'La fecha del acta no puede ser futura.',
            'type.required' => 'Selecciona el tipo de acta.',
            'type.in' => 'El tipo de acta no es válido.',
            'title.required' => 'Ingresa el título del acta.',
            'title.max' => 'El título no debe superar los 150 caracteres.',
            'description.max' => 'La descripción no debe superar los 5000 caracteres.',
        ];
    }
}
