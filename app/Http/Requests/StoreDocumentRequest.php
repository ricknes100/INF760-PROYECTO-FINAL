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
            // Extensión del nombre + tipo MIME REAL del contenido (no el que diga el navegador).
            'file' => [
                'required', 'file',
                'extensions:jpg,jpeg,png,pdf',
                'mimes:jpg,jpeg,png,pdf',
                'mimetypes:image/jpeg,image/png,application/pdf',
                'max:'.MemberFiles::DOCUMENT_MAX_KB,
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Selecciona el tipo de documento.',
            'type.in' => 'El tipo de documento no es válido.',
            'file.required' => 'Selecciona un archivo.',
            'file.file' => 'El documento debe ser un archivo.',
            'file.uploaded' => 'No se pudo subir el archivo: el servidor rechazó la subida.',
            'file.extensions' => 'El archivo debe ser JPG, PNG o PDF.',
            'file.mimes' => 'El contenido del archivo debe ser una imagen JPG, PNG o un PDF válido.',
            'file.mimetypes' => 'El contenido del archivo debe ser una imagen JPG, PNG o un PDF válido.',
            'file.max' => 'El archivo no debe superar los 5 MB.',
        ];
    }
}
