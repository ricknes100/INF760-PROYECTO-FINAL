<?php

namespace App\Support;

use App\Models\Document;
use App\Models\Member;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Archivos del afiliado (foto y documentos) en el disco PRIVADO (storage/app/private).
 * Siempre con nombre aleatorio; el nombre original solo se guarda como texto para mostrar.
 */
class MemberFiles
{
    public const DISK = 'local';

    public const PHOTO_MAX_KB = 2048;      // 2 MB
    public const DOCUMENT_MAX_KB = 5120;   // 5 MB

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
            'photo.uploaded' => 'No se pudo subir la foto: supera el tamaño permitido por el servidor (máximo 2 MB).',
            'photo.extensions' => 'La foto debe ser JPG o PNG.',
            'photo.mimes' => 'La foto debe ser una imagen JPG o PNG válida.',
            'photo.mimetypes' => 'La foto debe ser una imagen JPG o PNG válida.',
            'photo.max' => 'La foto no debe superar los 2 MB.',
        ];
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
