<?php

use App\Models\Line;
use App\Support\LineIdentifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);
require_once __DIR__.'/../../Helpers/assignments.php';

test('UT-LineIdentifier: owners/labels/options reflejan la regla 1:1 con parejas X/B', function () {
    $pairs = makeLinePairs(['J']);
    $x = Line::create(['name' => 'X', 'direction' => 'ida', 'color' => '000000', 'active' => true]);
    $b = Line::create(['name' => 'B', 'direction' => 'vuelta', 'color' => '000000', 'active' => true]);
    \App\Support\LinePairing::link($x, $b);

    $owners = LineIdentifier::owners();
    expect($owners)->toHaveKeys(['j', 'x', 'b'])
        ->and($owners['j']['label'])->toBe('J')
        ->and($owners['x']['label'])->toBe('X/B')
        ->and($owners['b']['ids'])->toEqualCanonicalizing([$x->id, $b->id]);

    $labels = LineIdentifier::labels();
    expect($labels[$x->id])->toBe('X/B')->and($labels[$b->id])->toBe('X/B')->and($labels[$pairs['J']['ida']->id])->toBe('J');

    $options = LineIdentifier::options();
    expect(collect($options)->pluck('label')->all())->toBe(['J', 'X/B'])
        ->and(collect($options)->pluck('id')->all())->toBe([$pairs['J']['ida']->id, $x->id]);
});

test('UT-LineIdentifier: takenErrors detecta un identificador de otra línea y respeta las filas propias', function () {
    $pairs = makeLinePairs(['J']);
    $x = Line::create(['name' => 'X', 'direction' => 'ida', 'color' => '000000', 'active' => true]);
    $b = Line::create(['name' => 'B', 'direction' => 'vuelta', 'color' => '000000', 'active' => true]);
    \App\Support\LinePairing::link($x, $b);
    $own = [$pairs['J']['ida']->id, $pairs['J']['vuelta']->id];

    expect(LineIdentifier::takenErrors(['name' => 'j']))->toHaveKey('name')
        ->and(LineIdentifier::takenErrors(['name' => 'j'])['name'])->toContain('ya está en uso')
        ->and(LineIdentifier::takenErrors(['name' => 'j'], $own))->toBe([])
        ->and(LineIdentifier::takenErrors(['name' => 'Nuevo']))->toBe([])
        ->and(LineIdentifier::takenErrors(['ida.name' => 'b'])['ida.name'])->toContain('ya pertenece a la línea X/B')
        ->and(LineIdentifier::takenErrors(['name' => 'B'], [$x->id, null]))->toHaveKey('name');
});

test('UT-LineIdentifier: lock() se ejecuta en SQLite sin error y no cambia las líneas', function () {
    $line = makeLinePairs(['K'])['K']['ida'];

    LineIdentifier::lock();

    expect($line->fresh()->active)->toBeTrue();
});
