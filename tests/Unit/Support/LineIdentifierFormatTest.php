<?php

use App\Support\LineIdentifier;

test('UT-LineIdentifier: normalize recorta y pasa a mayúsculas; lo que no es texto no se toca', function () {
    expect(LineIdentifier::normalize('  ab '))->toBe('AB')
        ->and(LineIdentifier::normalize('ñu'))->toBe('ÑU')
        ->and(LineIdentifier::normalize(null))->toBeNull()
        ->and(LineIdentifier::normalize(5))->toBe(5)
        ->and(LineIdentifier::normalize(''))->toBe('');
});

test('UT-LineIdentifier: key ignora mayúsculas, tildes y espacios', function () {
    expect(LineIdentifier::key(' Á l '))->toBe('al')
        ->and(LineIdentifier::key('ABC'))->toBe(LineIdentifier::key('a b c'))
        ->and(LineIdentifier::key(null))->toBe('')
        ->and(LineIdentifier::key('Ñ'))->toBe('ñ');
});

test('UT-LineIdentifier: formato válido de 1 a 10 letras', function (string $value) {
    expect(LineIdentifier::formatError($value))->toBeNull();
})->with(['una letra' => 'A', 'diez letras' => 'ABCDEFGHIJ', 'con ñ y tilde' => 'ÑANDÚ', 'minúsculas' => 'abc']);

test('UT-LineIdentifier: formato inválido con su mensaje', function (string $value, string $contains) {
    expect(LineIdentifier::formatError($value))->toContain($contains);
})->with([
    'once letras' => ['ABCDEFGHIJK', 'más de 10'],
    'con número' => ['A1', 'solo admite letras'],
    'solo número' => ['7', 'solo admite letras'],
    'con espacio' => ['A B', 'solo admite letras'],
    'con símbolo' => ['A-B', 'solo admite letras'],
    'vacío' => ['', 'solo admite letras'],
    'palabra línea con tilde' => ['LÍNEA', 'sin la palabra'],
    'palabra linea' => ['linea', 'sin la palabra'],
    'línea con espacios' => ['l i n e a', 'sin la palabra'],
    'línea y número' => ['Línea 5', 'sin la palabra'],
    'contiene la palabra' => ['ALINEACION', 'sin la palabra'],
    'once letras con línea (gana línea)' => ['LINEAXXXXXX', 'sin la palabra'],
]);

test('UT-LineIdentifier: label une ida y vuelta solo si difieren', function (?string $ida, ?string $vuelta, string $expected) {
    expect(LineIdentifier::label($ida, $vuelta))->toBe($expected);
})->with([
    'iguales' => ['J', 'J', 'J'],
    'iguales sin mayúsculas' => ['J', 'j', 'J'],
    'iguales sin tilde' => ['Á', 'a', 'Á'],
    'distintas' => ['X', 'B', 'X/B'],
    'solo ida' => ['A', null, 'A'],
    'solo vuelta' => [null, 'B', 'B'],
    'ninguna' => [null, null, ''],
]);
