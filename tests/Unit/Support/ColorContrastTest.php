<?php

use App\Support\ColorContrast;

test('UT-ColorContrast: fondo claro usa texto negro y fondo oscuro usa texto blanco', function (string $hex, string $expected) {
    expect(ColorContrast::textOn($hex))->toBe($expected);
})->with([
    'blanco' => ['#ffffff', '#000000'],
    'negro' => ['#000000', '#ffffff'],
    'amarillo' => ['#ffff00', '#000000'],
    'azul puro' => ['#0000ff', '#ffffff'],
    'sin almohadilla' => ['000000', '#ffffff'],
    'mayúsculas' => ['#FFFFFF', '#000000'],
    'doble almohadilla' => ['##000', '#ffffff'],
]);

test('UT-ColorContrast: hex abreviado de 3 dígitos se expande', function () {
    expect(ColorContrast::textOn('#fff'))->toBe('#000000')
        ->and(ColorContrast::textOn('#000'))->toBe('#ffffff')
        ->and(ColorContrast::textOn('#f00'))->toBe(ColorContrast::textOn('#ff0000'));
});

test('UT-ColorContrast: límite de luminancia entre #757575 y #767676', function () {
    // El umbral está donde el contraste contra blanco iguala al contraste contra negro (L ≈ 0,179).
    expect(ColorContrast::textOn('#757575'))->toBe('#ffffff')
        ->and(ColorContrast::textOn('#767676'))->toBe('#000000');
});

test('UT-ColorContrast: valores inválidos usan el color por defecto (#0ea5e9 → texto negro)', function (string $hex) {
    expect(ColorContrast::textOn($hex))->toBe(ColorContrast::textOn('#0ea5e9'))->toBe('#000000');
})->with(['vacío' => '', 'no hexadecimal' => 'zzzzzz', 'siete dígitos' => '#1234567', 'con espacios' => '#12 456']);

test('UT-ColorContrast: hex de 4 a 5 dígitos se completa con ceros a la derecha', function () {
    expect(ColorContrast::textOn('#ffff'))->toBe(ColorContrast::textOn('#ffff00'));
});
