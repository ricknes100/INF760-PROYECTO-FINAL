<?php

use App\Models\Line;
use App\Models\Stop;
use App\Models\User;
use App\Support\LineIdentifier;
use App\Support\LinePairing;
use Database\Seeders\RolePermissionSeeder;

require_once __DIR__.'/../Helpers/assignments.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->stops = collect(range(1, 3))->map(fn ($i) => Stop::create([
        'name' => "Identificador $i", 'latitude' => -19.5 - $i / 500, 'longitude' => -65.7 - $i / 500,
    ]))->all();
});

/** Payload de alta: un identificador (mismo) o dos (distinto por sentido). */
function liPayload(array $stops, string $ida, ?string $vuelta = null): array
{
    $dir = fn (array $list) => [
        'path' => collect($list)->map(fn ($s) => ['lat' => (float) $s->latitude, 'lng' => (float) $s->longitude])->all(),
        'stops' => collect($list)->map(fn ($s) => ['id' => $s->id, 'inBanner' => true])->all(),
    ];
    $payload = ['color' => '112233', 'ida' => $dir($stops), 'vuelta' => $dir(array_reverse($stops))];

    if ($vuelta === null) {
        return $payload + ['mode' => 'same', 'name' => $ida];
    }

    $payload['mode'] = 'different';
    $payload['ida']['name'] = $ida;
    $payload['vuelta']['name'] = $vuelta;

    return $payload;
}

/** [identificador de la ida, identificador de la vuelta] de la línea de la fila dada. */
function liNames(Line $line): array
{
    $line = $line->fresh();

    return [$line->name, $line->pair->name];
}

function liLine(string $ida, string $vuelta): Line
{
    $a = Line::create(['name' => $ida, 'direction' => 'ida', 'color' => '000', 'active' => true]);
    $b = Line::create(['name' => $vuelta, 'direction' => 'vuelta', 'color' => '000', 'active' => true]);
    LinePairing::link($a, $b);

    return $a->fresh();
}

it('guarda el identificador recortado y en mayúsculas', function () {
    $this->actingAs($this->admin)->post('/lines', liPayload($this->stops, '  x ', 'b-2'))->assertSessionHasNoErrors();

    $ida = Line::where('direction', 'ida')->sole();
    expect(liNames($ida))->toBe(['X', 'B-2'])->and($ida->label)->toBe('X/B-2')
        ->and($ida->pair->label)->toBe('X/B-2');
});

it('rechaza formatos inválidos', function (string $value, string $fragment) {
    $this->actingAs($this->admin)->post('/lines', liPayload($this->stops, $value))->assertSessionHasErrors('name');

    expect(session('errors')->first('name'))->toContain($fragment)->and(Line::count())->toBe(0);
})->with([
    'con la palabra línea' => ['Línea A', 'sin la palabra'],
    'sin tilde' => ['linea1', 'sin la palabra'],
    'con barra' => ['X/B', 'solo admite'],
    'con espacio' => ['A B', 'solo admite'],
    'muy largo' => ['ABCDEFGHIJK', 'más de 10'],
    'vacío' => ['   ', 'obligatorio'],
]);

it('en modo distinto exige dos identificadores diferentes', function () {
    $this->actingAs($this->admin)->post('/lines', liPayload($this->stops, 'x', 'X'))
        ->assertSessionHasErrors(['vuelta.name' => 'La ida y la vuelta deben tener identificadores distintos.']);
    $this->actingAs($this->admin)->post('/lines', liPayload($this->stops, 'X', ''))->assertSessionHasErrors('vuelta.name');

    expect(Line::count())->toBe(0);
});

it('cada identificador pertenece a una sola línea (alta)', function (string $ida, ?string $vuelta, string $field, string $message) {
    liLine('M', 'B');
    liLine('J', 'J');

    $this->actingAs($this->admin)->post('/lines', liPayload($this->stops, $ida, $vuelta))
        ->assertSessionHasErrors([$field => $message]);

    expect(Line::count())->toBe(4);
})->with([
    'como ida' => ['B', 'Z', 'ida.name', 'El identificador B ya pertenece a la línea M/B; cada identificador solo puede pertenecer a una línea.'],
    'como vuelta' => ['Z', 'm', 'vuelta.name', 'El identificador M ya pertenece a la línea M/B; cada identificador solo puede pertenecer a una línea.'],
    'mismo para ambas' => ['J', null, 'name', 'El identificador J ya está en uso.'],
    'reutilizar J como vuelta' => ['Z', 'J', 'vuelta.name', 'El identificador J ya está en uso.'],
]);

it('editar cambia de modo, intercambia sentidos y respeta la regla 1:1', function () {
    $line = liLine('J', 'J');
    liLine('M', 'P');
    $put = fn (array $data) => $this->actingAs($this->admin)->put("/lines/{$line->id}", $data);

    $put(['mode' => 'different', 'ida' => ['name' => 'X'], 'vuelta' => ['name' => 'B']])->assertSessionHasNoErrors();
    expect(liNames($line))->toBe(['X', 'B']);

    $put(['mode' => 'different', 'ida' => ['name' => 'B'], 'vuelta' => ['name' => 'X']])->assertSessionHasNoErrors();
    expect(liNames($line))->toBe(['B', 'X']);

    $put(['mode' => 'different', 'ida' => ['name' => 'B'], 'vuelta' => ['name' => 'P']])->assertSessionHasErrors('vuelta.name');
    expect(liNames($line))->toBe(['B', 'X']);

    $put(['mode' => 'same', 'name' => 'x'])->assertSessionHasNoErrors();
    expect(liNames($line))->toBe(['X', 'X'])->and($line->fresh()->label)->toBe('X');
});

it('el modelo impide mover un identificador a otra línea', function () {
    $line = liLine('M', 'B');

    expect(fn () => Line::create(['name' => 'b', 'direction' => 'ida', 'color' => '000', 'active' => true]))
        ->toThrow(LogicException::class);
    $other = liLine('Q', 'R');
    expect(fn () => $other->update(['name' => 'M']))->toThrow(LogicException::class)
        ->and(liNames($line))->toBe(['M', 'B']);
});

it('compara sin distinguir mayúsculas, tildes ni espacios (también la Ñ)', function () {
    liLine('Ñ', 'Á1');

    expect(LineIdentifier::takenErrors(['name' => 'ñ']))->toHaveKey('name')
        ->and(LineIdentifier::takenErrors(['name' => ' a 1 ']))->toHaveKey('name')
        ->and(LineIdentifier::takenErrors(['name' => 'N']))->toBe([]);
});

it('lines:pair no toca ni reporta como sueltas las líneas X/B ya enlazadas', function () {
    $line = liLine('X', 'B');

    $report = LinePairing::backfill();

    expect($report['already'])->toBe(1)->and($report['unpaired'])->toBe([])->and($report['duplicates'])->toBe([])
        ->and(liNames($line))->toBe(['X', 'B']);
});

it('muestra X/B en el listado, Paradas, Asignaciones, el informe y el PDF', function () {
    $this->actingAs($this->admin)->post('/lines', liPayload($this->stops, 'X', 'B'))->assertSessionHasNoErrors();
    $ida = Line::where('name', 'X')->sole();
    $member = makeEligibleMember();
    // Asignación guardada en la fila "vuelta": debe mostrarse igual como la línea completa.
    $member->lines()->attach($ida->pair_id, ['date' => today()->toDateString(), 'status' => 'aprobado']);
    $manager = User::factory()->create()->assignRole('manager');
    $props = fn (User $u, string $url) => $this->actingAs($u)->get($url)->viewData('page')['props'];

    $card = $props($this->admin, '/lines')['lines']['data'][0];
    expect($card['label'])->toBe('X/B')->and($card['identifiers'])->toBe(['ida' => 'X', 'vuelta' => 'B'])
        ->and($props($this->admin, '/lines?q=b')['lines']['total'])->toBe(1)
        ->and($props($this->admin, '/stops')['stops']['data'][0]['lines'][0]['label'])->toBe('X/B')
        ->and($props($this->admin, "/assignments?line={$ida->id}")['assignments'][0]['line']['label'])->toBe('X/B');

    $report = $props($manager, "/reports?tab=assignments&line={$ida->id}")['assignments'];
    expect($report['by_line'][0]['label'])->toBe('X/B')
        ->and($report['rows']['data'][0]['line'])->toBe('X/B')
        ->and($report['lines'])->toBe([['id' => $ida->id, 'label' => 'X/B']]);

    $this->actingAs($this->admin)->get("/lines/{$ida->id}/report?download=1")->assertOk()
        ->assertDownload('linea-X-B-'.now()->setTimezone('America/La_Paz')->format('Y-m-d').'.pdf');
});
