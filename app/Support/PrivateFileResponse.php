<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sirve un archivo del disco PRIVADO con cabeceras seguras (documentos de afiliados, actas...). */
class PrivateFileResponse
{
    private const MIME = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf'];

    /**
     * 404 si el archivo no existe en disco. El Content-Type sale del formato GUARDADO
     * (no del que declare el cliente) y el nombre de descarga lleva la extensión real.
     */
    public static function make(string $path, string $originalName, string $format, string $disposition): StreamedResponse
    {
        $disk = Storage::disk(MemberFiles::DISK);
        abort_unless($disk->exists($path), 404);

        $downloadName = pathinfo($originalName, PATHINFO_FILENAME).'.'.$format;

        return $disk->response($path, $downloadName, [
            'Content-Type' => self::MIME[$format] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $disposition);
    }
}
