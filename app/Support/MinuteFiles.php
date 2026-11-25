<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Archivos de las actas: mismo disco privado que MemberFiles (carpeta minutes/, nombre aleatorio).
 * Reutiliza de MemberFiles el disco, los formatos, el borrado y la detección de subidas rechazadas.
 */
class MinuteFiles
{
    public const MAX_KB = 10240;   // 10 MB
    public const DIR = 'minutes';

    public function __construct(private MemberFiles $files)
    {
    }

    /** Extensión + MIME REAL del contenido + tamaño máximo. */
    public static function rules(bool $required): array
    {
        return [
            $required ? 'required' : 'nullable', 'file',
            'extensions:jpg,jpeg,png,pdf', 'mimes:jpg,jpeg,png,pdf',
            'mimetypes:image/jpeg,image/png,application/pdf',
            'max:'.self::MAX_KB,
        ];
    }

    public static function messages(): array
    {
        return [
            'file.required' => 'Selecciona el archivo del acta.',
            'file.file' => 'El acta debe ser un archivo.',
            'file.uploaded' => 'No se pudo subir el archivo: el servidor rechazó la subida.',
            'file.extensions' => 'El archivo debe ser JPG, PNG o PDF.',
            'file.mimes' => 'El contenido del archivo debe ser una imagen JPG, PNG o un PDF válido.',
            'file.mimetypes' => 'El contenido del archivo debe ser una imagen JPG, PNG o un PDF válido.',
            'file.max' => 'El archivo no debe superar los 10 MB.',
        ];
    }

    /** Si PHP rechazó la subida, informa la causa real (límite, carpeta temporal...). */
    public static function failIfUploadRejected(?UploadedFile $file): void
    {
        MemberFiles::failIfUploadRejected($file, 'file', 'el archivo', '10 MB');
    }

    /**
     * Guarda el archivo y devuelve los datos para el registro.
     *
     * @return array{file_path: string, file_name: string, file_format: string, file_size: int}
     */
    public function store(UploadedFile $file): array
    {
        $format = MemberFiles::FORMATS[$file->getMimeType()] ?? $file->guessExtension();
        $size = (int) $file->getSize();

        return [
            'file_path' => $this->files->disk()->putFile(self::DIR, $file),   // nombre aleatorio
            // Solo para mostrar: sin separadores de ruta ni caracteres de control.
            'file_name' => mb_substr(preg_replace('/[\\\\\/\x00-\x1F]+/', '_', $file->getClientOriginalName()), 0, 255),
            'file_format' => $format,
            'file_size' => $size,
        ];
    }

    public function delete(string|array|null $paths): void
    {
        $this->files->delete($paths);
    }
}
