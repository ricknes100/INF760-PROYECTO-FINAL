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
            'file.uploaded' => 'No se pudo subir el archivo: supera el tamaño permitido por el servidor (máximo 5 MB).',
            'file.extensions' => 'El archivo debe ser JPG, PNG o PDF.',
            'file.mimes' => 'El contenido del archivo debe ser una imagen JPG, PNG o un PDF válido.',
            'file.mimetypes' => 'El contenido del archivo debe ser una imagen JPG, PNG o un PDF válido.',
            'file.max' => 'El archivo no debe superar los 5 MB.',
        ];
    }
}
