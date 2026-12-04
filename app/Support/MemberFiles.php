<?php

namespace App\Support;

use App\Models\Document;
use App\Models\Member;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Archivos del afiliado (foto y documentos) en el disco PRIVADO (storage/app/private).
 * Siempre con nombre aleatorio; el nombre original solo se guarda como texto para mostrar.
 */
class MemberFiles
{
    public const DISK = 'local';

    public const PHOTO_MAX_KB = 2048;      // 2 MB
    public const DOCUMENT_MAX_KB = 5120;   // 5 MB
    public const DOCUMENTS_MAX_COUNT = 5;  // por alta de afiliado (useUploads.js: DOCUMENT_LIMITS)

    /** MIME real => formato guardado. */
    public const FORMATS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    /** Reglas de validación de la foto (extensión + contenido real + tamaño). */
    public static function photoRules(): array
    {
        return ['nullable', 'file', 'extensions:jpg,jpeg,png', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:'.self::PHOTO_MAX_KB];
    }

    public static function photoMessages(): array
    {
        return [
            'photo.file' => 'La foto debe ser un archivo.',
            'photo.uploaded' => 'No se pudo subir la foto: el servidor rechazó el archivo.',
            'photo.extensions' => 'La foto debe ser JPG o PNG.',
            'photo.mimes' => 'La foto debe ser una imagen JPG o PNG válida.',
            'photo.mimetypes' => 'La foto debe ser una imagen JPG o PNG válida.',
            'photo.max' => 'La foto no debe superar los 2 MB.',
        ];
    }

    /** Reglas de un documento: extensión del nombre + tipo MIME REAL del contenido + tamaño. */
    public static function documentRules(bool $required = true): array
    {
        return [
            $required ? 'required' : 'nullable', 'file',
            'extensions:jpg,jpeg,png,pdf',
            'mimes:jpg,jpeg,png,pdf',
            'mimetypes:image/jpeg,image/png,application/pdf',
            'max:'.self::DOCUMENT_MAX_KB,
        ];
    }

    public static function documentMessages(string $prefix = 'file'): array
    {
        return [
            "$prefix.required" => 'Selecciona un archivo.',
            "$prefix.file" => 'El documento debe ser un archivo.',
            "$prefix.uploaded" => 'No se pudo subir el archivo: el servidor rechazó la subida.',
            "$prefix.extensions" => 'El archivo debe ser JPG, PNG o PDF.',
            "$prefix.mimes" => 'El contenido del archivo debe ser una imagen JPG, PNG o un PDF válido.',
            "$prefix.mimetypes" => 'El contenido del archivo debe ser una imagen JPG, PNG o un PDF válido.',
            "$prefix.max" => 'El archivo no debe superar los 5 MB.',
        ];
    }

    /**
     * Si PHP rechazó la subida (el archivo ni siquiera llegó a validarse), devuelve
     * un mensaje en español con la causa REAL. Antes todos los errores de subida
     * decían "supera el tamaño", aunque fueran otra cosa (carpeta temporal, escritura...).
     * También deja constancia en el log para poder diagnosticar.
     */
    public static function uploadFailure(?UploadedFile $file, string $field, string $what, string $appLimit): ?string
    {
        if ($file === null || $file->isValid()) {
            return null;
        }

        $code = $file->getError();
        $phpLimit = ini_get('upload_max_filesize');

        Log::warning('Subida rechazada por PHP', [
            'campo' => $field,
            'codigo_error' => $code,
            'detalle' => $file->getErrorMessage(),
            'upload_max_filesize' => $phpLimit,
            'post_max_size' => ini_get('post_max_size'),
            'tmp_dir' => ini_get('upload_tmp_dir') ?: sys_get_temp_dir(),
        ]);

        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "No se pudo subir {$what}: supera el límite de subida del servidor PHP "
                ."(upload_max_filesize = {$phpLimit}). El límite de la aplicación es {$appLimit}; "
                .'el del servidor debe ser igual o mayor.',
            UPLOAD_ERR_PARTIAL => "No se pudo subir {$what}: la subida se interrumpió. Inténtalo de nuevo.",
            UPLOAD_ERR_NO_FILE => "No se recibió {$what}.",
            UPLOAD_ERR_NO_TMP_DIR => "No se pudo subir {$what}: el servidor no tiene carpeta temporal para subidas (código {$code}).",
            UPLOAD_ERR_CANT_WRITE => "No se pudo subir {$what}: el servidor no pudo escribir el archivo temporal (código {$code}).",
            UPLOAD_ERR_EXTENSION => "No se pudo subir {$what}: una extensión de PHP detuvo la subida (código {$code}).",
            default => "No se pudo subir {$what} (error {$code}).",
        };
    }

    /** Lanza un error de validación claro si PHP rechazó la subida de $field. */
    public static function failIfUploadRejected(?UploadedFile $file, string $field, string $what, string $appLimit): void
    {
        if ($message = self::uploadFailure($file, $field, $what, $appLimit)) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    public function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    /** Guarda la foto y devuelve la ruta (solo la ruta va a la base de datos). */
    public function storePhoto(UploadedFile $file): string
    {
        return $this->disk()->putFile('photos', $file);   // nombre aleatorio, extensión según el contenido
    }

    public function storeDocument(Member $member, UploadedFile $file, string $type): Document
    {
        $path = $this->disk()->putFile("documents/{$member->id}", $file);

        try {
            return $member->documents()->create([
                'type' => $type,
                // Solo para mostrar: sin separadores de ruta ni caracteres de control.
                'name' => mb_substr(preg_replace('/[\\\\\/\x00-\x1F]+/', '_', $file->getClientOriginalName()), 0, 255),
                'path' => $path,
                'format' => self::FORMATS[$file->getMimeType()] ?? $file->guessExtension(),
                'size' => $file->getSize(),
            ]);
        } catch (\Throwable $e) {
            $this->disk()->delete($path);   // no dejar el archivo suelto si falla el registro

            throw $e;
        }
    }

    /** Borra archivos del disco (ignora nulos y los que no existan). */
    public function delete(string|array|null $paths): void
    {
        $paths = array_filter((array) $paths);

        if ($paths) {
            $this->disk()->delete($paths);
        }
    }

    /** Borra toda la carpeta de documentos de un afiliado. */
    public function deleteMemberDirectory(int $memberId): void
    {
        $this->disk()->deleteDirectory("documents/{$memberId}");
    }
}
