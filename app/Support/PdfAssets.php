<?php

namespace App\Support;

/** Recursos locales para los PDF: dompdf no carga SVG ni URLs remotas. */
class PdfAssets
{
    /** Logo del sindicato (PNG) como data URI, leído una sola vez por petición. */
    public static function logo(): string
    {
        static $logo = null;

        return $logo ??= 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/logo-sindicato.png')));
    }
}
