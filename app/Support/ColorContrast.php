<?php

namespace App\Support;

/** Texto blanco o negro según la luminosidad del color de fondo (luminancia relativa WCAG). */
class ColorContrast
{
    public static function textOn(string $hex): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        $hex = str_pad(preg_match('/^[0-9a-fA-F]{1,6}$/', $hex) ? $hex : '0ea5e9', 6, '0');

        $lin = fn (int $c) => ($c /= 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        $l = 0.2126 * $lin(hexdec(substr($hex, 0, 2))) + 0.7152 * $lin(hexdec(substr($hex, 2, 2))) + 0.0722 * $lin(hexdec(substr($hex, 4, 2)));

        // Contraste contra blanco ((1.05)/(l+0.05)) frente a negro ((l+0.05)/0.05): gana el mayor.
        return (1.05 / ($l + 0.05)) >= (($l + 0.05) / 0.05) ? '#ffffff' : '#000000';
    }
}
