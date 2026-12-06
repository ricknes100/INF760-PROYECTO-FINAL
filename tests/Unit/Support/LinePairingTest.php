<?php

use App\Models\Line;
use App\Support\LinePairing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function pairLine(string $name, string $direction): Line
{
    return Line::create(['name' => $name, 'direction' => $direction, 'color' => '000000', 'active' => true]);
}

test('UT-LinePairing: link enlaza ambas filas de forma cruzada y sincroniza los modelos', function () {
    [$a, $b] = [pairLine('A', 'ida'), pairLine('A', 'vuelta')];

    LinePairing::link($a, $b);

    expect($a->pair_id)->toBe($b->id)->and($b->pair_id)->toBe($a->id)
        ->and(DB::table('lines')->where('id', $a->id)->value('pair_id'))->toBe($b->id)
        ->and($a->isDirty())->toBeFalse();
});

test('UT-LinePairing: link rechaza la misma fila y dos filas del mismo sentido', function () {
    $a = pairLine('A', 'ida');
    $b = pairLine('B', 'ida');

    expect(fn () => LinePairing::link($a, $a))->toThrow(InvalidArgumentException::class)
        ->and(fn () => LinePairing::link($a, $b))->toThrow(InvalidArgumentException::class, 'ida y una vuelta');
});

test('UT-LinePairing: backfill une ida+vuelta sueltas; con dry-run no escribe; es idempotente', function () {
    pairLine('A', 'ida');
    pairLine('A', 'vuelta');

    $dry = LinePairing::backfill(dry: true);
    expect($dry['linked'])->toBe(['A'])->and(DB::table('lines')->whereNotNull('pair_id')->count())->toBe(0);

    $real = LinePairing::backfill();
    expect($real['linked'])->toBe(['A'])->and(DB::table('lines')->whereNotNull('pair_id')->count())->toBe(2);

    $again = LinePairing::backfill();
    expect($again['linked'])->toBe([])->and($again['already'])->toBe(1);
});

test('UT-LinePairing: backfill informa sueltas sin pareja y no inventa la dirección faltante', function () {
    pairLine('B', 'ida');

    $r = LinePairing::backfill();

    expect($r['unpaired'])->toBe([['name' => 'B', 'direction' => 'ida']])->and($r['linked'])->toBe([]);
});

test('UT-LinePairing: un identificador ya usado por una pareja se informa como duplicado', function () {
    [$a, $b] = [pairLine('X', 'ida'), pairLine('X', 'vuelta')];
    LinePairing::link($a, $b);
    DB::table('lines')->insert(['name' => 'x', 'direction' => 'ida', 'color' => '000000', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);

    expect(LinePairing::backfill()['duplicates'])->toBe(['x']);
});

test('UT-LinePairing: parejas ya enlazadas con el mismo sentido se reportan en same_direction', function () {
    $a = pairLine('M', 'ida');
    $b = pairLine('N', 'ida');
    DB::table('lines')->where('id', $a->id)->update(['pair_id' => $b->id]);
    DB::table('lines')->where('id', $b->id)->update(['pair_id' => $a->id]);

    expect(LinePairing::backfill()['same_direction'])->toEqualCanonicalizing(['M', 'N']);
});
