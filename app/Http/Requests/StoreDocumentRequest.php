<?php

namespace App\Http\Requests;

use App\Models\Document;
use App\Support\MemberFiles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
{
    /** El permiso (members.edit) lo exige el middleware de la ruta. */
    public function authorize(): bool
    {
        return true;
    }

    /** Si PHP rechazó la subida, se informa la causa real antes de validar el contenido. */
    protected function prepareForValidation(): void
    {
        MemberFiles::failIfUploadRejected($this->file('file'), 'file', 'el archivo', '5 MB');
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(Document::TYPES)],
            'file' => MemberFiles::documentRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Selecciona el tipo de documento.',
            'type.in' => 'El tipo de documento no es válido.',
        ] + MemberFiles::documentMessages();
    }
}
