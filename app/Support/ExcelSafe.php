<?php

namespace App\Support;

/** Protección contra inyección de fórmulas en celdas de Excel. */
class ExcelSafe
{
    /**
     * Un texto que empiece con =, +, - o @ (o tabulación / retorno) Excel lo interpretaría como
     * fórmula: se escribe con una comilla simple al inicio para que quede como texto.
     */
    public static function text(?string $value): string
    {
        $value ??= '';

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
