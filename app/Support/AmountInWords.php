<?php

namespace App\Support;

/** Monto en letras en español: "Sesenta 00/100 bolivianos". Sin depender de ext-intl. */
class AmountInWords
{
    private const UNITS = [
        'cero', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez',
        'once', 'doce', 'trece', 'catorce', 'quince', 'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve',
        'veinte', 'veintiuno', 'veintidós', 'veintitrés', 'veinticuatro', 'veinticinco', 'veintiséis',
        'veintisiete', 'veintiocho', 'veintinueve',
    ];

    private const TENS = [3 => 'treinta', 4 => 'cuarenta', 5 => 'cincuenta', 6 => 'sesenta', 7 => 'setenta', 8 => 'ochenta', 9 => 'noventa'];

    private const HUNDREDS = [
        1 => 'ciento', 2 => 'doscientos', 3 => 'trescientos', 4 => 'cuatrocientos', 5 => 'quinientos',
        6 => 'seiscientos', 7 => 'setecientos', 8 => 'ochocientos', 9 => 'novecientos',
    ];

    /** "Sesenta 00/100 bolivianos" */
    public static function bolivianos(float|int|string $amount): string
    {
        $cents = (int) round(((float) $amount) * 100);
        $integer = intdiv($cents, 100);
        $decimals = $cents % 100;

        $words = self::integer($integer);
        $words = mb_strtoupper(mb_substr($words, 0, 1)).mb_substr($words, 1);

        return sprintf('%s %02d/100 bolivianos', $words, $decimals);
    }

    /** Número entero en letras, en minúsculas. */
    public static function integer(int $n): string
    {
        if ($n < 0) {
            return 'menos '.self::integer(-$n);
        }
        if ($n < 30) {
            return self::UNITS[$n];
        }
        if ($n < 100) {
            $unit = $n % 10;

            return self::TENS[intdiv($n, 10)].($unit ? ' y '.self::UNITS[$unit] : '');
        }
        if ($n === 100) {
            return 'cien';
        }
        if ($n < 1000) {
            $rest = $n % 100;

            return self::HUNDREDS[intdiv($n, 100)].($rest ? ' '.self::integer($rest) : '');
        }
        if ($n < 1_000_000) {
            $thousands = intdiv($n, 1000);
            $rest = $n % 1000;
            $head = $thousands === 1 ? 'mil' : self::apocope($thousands).' mil';

            return $head.($rest ? ' '.self::integer($rest) : '');
        }

        $millions = intdiv($n, 1_000_000);
        $rest = $n % 1_000_000;
        $head = $millions === 1 ? 'un millón' : self::apocope($millions).' millones';

        return $head.($rest ? ' '.self::integer($rest) : '');
    }

    /** "uno" → "un", "veintiuno" → "veintiún" cuando precede a mil/millones (y "ciento uno" → "ciento un"). */
    private static function apocope(int $n): string
    {
        $words = self::integer($n);

        return preg_replace(['/\buno$/u', '/\bveintiuno$/u'], ['un', 'veintiún'], $words);
    }
}
