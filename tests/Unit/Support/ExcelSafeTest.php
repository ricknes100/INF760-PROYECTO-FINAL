<?php

use App\Support\ExcelSafe;

// Caja blanca: ramas de ExcelSafe::text (null, sin prefijo peligroso, cada prefijo peligroso).

test('UT-ExcelSafe: un texto que empieza con un carácter de fórmula se antepone con comilla', function (string $input) {
    expect(ExcelSafe::text($input))->toBe("'".$input);
})->with(['igual' => '=1+1', 'más' => '+cmd', 'menos' => '-2+3', 'arroba' => '@SUM(A1)', 'tabulación' => "\t=x", 'retorno' => "\r=x"]);

test('UT-ExcelSafe: texto normal, vacío y nulo no se alteran', function (?string $input, string $expected) {
    expect(ExcelSafe::text($input))->toBe($expected);
})->with([
    'normal' => ['Juan Pérez', 'Juan Pérez'],
    'vacío' => ['', ''],
    'nulo' => [null, ''],
    'signo en medio' => ['a=b', 'a=b'],
    'espacio antes del igual' => [' =x', ' =x'],
    'salto de línea inicial' => ["\n=x", "\n=x"],
    'número positivo' => ['100', '100'],
]);
