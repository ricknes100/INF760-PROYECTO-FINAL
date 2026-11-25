<?php

namespace App\Http\Requests;

use App\Support\MemberFiles;
use Illuminate\Foundation\Http\FormRequest;

class ImportMembersRequest extends FormRequest
{
    public const MAX_KB = 5120;   // 5 MB

    /** El permiso (members.create) lo exige el middleware de la ruta y se repite en el controlador. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        MemberFiles::failIfUploadRejected($this->file('file'), 'file', 'el archivo', '5 MB');
    }

    /** Solo .xlsx: extensión + tipo MIME REAL del contenido (no el que declare el navegador) + tamaño. */
    public function rules(): array
    {
        return [
            'file' => [
                'required', 'file', 'extensions:xlsx',
                'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip',
                'max:'.self::MAX_KB,
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Selecciona el archivo .xlsx del padrón.',
            'file.file' => 'El padrón debe ser un archivo.',
            'file.uploaded' => 'No se pudo subir el archivo: el servidor rechazó la subida.',
            'file.extensions' => 'El archivo debe ser un Excel .xlsx.',
            'file.mimetypes' => 'El contenido del archivo no es un Excel .xlsx válido.',
            'file.max' => 'El archivo no debe superar los 5 MB.',
        ];
    }
}
