<?php

use App\Support\AmountInWords;

test('UT-AmountInWords: enteros en letras en los límites de cada tramo', function (int $n, string $words) {
    expect(AmountInWords::integer($n))->toBe($words);
})->with([
    [0, 'cero'], [1, 'uno'], [15, 'quince'], [16, 'dieciséis'], [20, 'veinte'], [21, 'veintiuno'], [29, 'veintinueve'],
    [30, 'treinta'], [31, 'treinta y uno'], [99, 'noventa y nueve'],
    [100, 'cien'], [101, 'ciento uno'], [200, 'doscientos'], [999, 'novecientos noventa y nueve'],
    [1000, 'mil'], [1001, 'mil uno'], [2000, 'dos mil'], [21000, 'veintiún mil'], [31000, 'treinta y un mil'],
    [101000, 'ciento un mil'], [999999, 'novecientos noventa y nueve mil novecientos noventa y nueve'],
    [1_000_000, 'un millón'], [1_000_001, 'un millón uno'], [2_000_000, 'dos millones'], [21_000_000, 'veintiún millones'],
    [-5, 'menos cinco'],
]);

test('UT-AmountInWords: bolivianos con formato Capitalizado NN/100', function ($amount, string $expected) {
    expect(AmountInWords::bolivianos($amount))->toBe($expected);
})->with([
    'sesenta' => [60, 'Sesenta 00/100 bolivianos'],
    'cero' => [0, 'Cero 00/100 bolivianos'],
    'centavos' => [0.5, 'Cero 50/100 bolivianos'],
    'texto' => ['150.75', 'Ciento cincuenta 75/100 bolivianos'],
    'un centavo' => [0.01, 'Cero 01/100 bolivianos'],
    'millar' => [1234.56, 'Mil doscientos treinta y cuatro 56/100 bolivianos'],
    'redondeo de centavos' => [29.999, 'Treinta 00/100 bolivianos'],
]);

test('UT-AmountInWords: un monto negativo con centavos no muestra el signo en los centavos', function () {
    // Defecto conocido (INC): intdiv/% en negativos dan "-25/100". Los montos reales siempre son > 0.
    expect(AmountInWords::bolivianos(-5.25))->toBe('Menos cinco 25/100 bolivianos');
})->group('incidencia');
