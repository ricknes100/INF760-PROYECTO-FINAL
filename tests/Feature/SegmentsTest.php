<?php

use App\Models\Line;
use App\Models\Segment;
use App\Models\Stop;
use App\Models\User;
use App\Support\Geo;
use App\Support\LineBuilder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Helpers/segments.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    [$this->a, $this->b, $this->c] = collect(['A', 'B', 'C'])->map(fn ($n, $i) => Stop::create([
        'name' => "Parada $n", 'latitude' => -19.58 - $i / 500, 'longitude' => -65.75 - $i / 500,
    ]))->all();
});

function sgPoint(Stop $s): array
{
    return ['lat' => (float) $s->latitude, 'lng' => (float) $s->longitude];
}

/** Un punto de paso entre dos paradas, desviado de la recta. */
function sgMid(Stop $from, Stop $to, float $off = 0.0005): array
{
    return [
        'lat' => round(((float) $from->latitude + (float) $to->latitude) / 2 + $off, 6),
        'lng' => round(((float) $from->longitude + (float) $to->longitude) / 2, 6),
    ];
}

/** Tres puntos de paso (el mínimo) entre dos paradas. */
function sgWays(Stop $from, Stop $to): array
{
    return [sgMid($from, $to, 0.0004), sgMid($from, $to, 0.0005), sgMid($from, $to, 0.0006)];
}

function sgData(Stop $from, Stop $to, array $over = []): array
{
    return $over + [
        'name' => "{$from->name} - {$to->name}", 'origin_stop_id' => $from->id, 'destination_stop_id' => $to->id,
        'waypoints' => sgWays($from, $to), 'available' => true, 'is_default' => false,
    ];
}

/** Línea antigua: trazo guardado sin vínculos con tramos. */
function sgLegacy(array $payload): void
{
    foreach (Line::DIRECTIONS as $direction) {
        $line = Line::create(['name' => 'OLD', 'direction' => $direction, 'color' => '000', 'active' => true]);
        LineBuilder::saveDirection($line, $payload[$direction]['path'], $payload[$direction]['stops']);
    }
}

function sgMake($test, Stop $from, Stop $to, array $over = []): Segment
{
    $data = sgData($from, $to, $over);
    $test->actingAs($test->admin)->post('/segments', $data)->assertSessionHasNoErrors();

    return Segment::where('name', $data['name'])->sole();
}

/** Línea de 3 paradas cuyo trazo usa los puntos de paso dados en cada tramo. */
function sgLine(array $stops, array $segments = [], string $name = 'SG', bool $dense = false): array
{
    $dir = function (array $stops, array $links) use ($dense) {
        $path = [sgPoint($stops[0])];
        for ($i = 1; $i < count($stops); $i++) {
            $inner = $dense ? sgWays($stops[$i - 1], $stops[$i]) : [sgMid($stops[$i - 1], $stops[$i])];
            array_push($path, ...$inner, ...[sgPoint($stops[$i])]);
        }

        return [
            'path' => $path,
            'stops' => array_map(fn ($s) => ['id' => $s->id, 'inBanner' => true], $stops),
            'segments' => $links ?: testLinks($stops),
        ];
    };

    return ['name' => $name, 'color' => '112233', 'ida' => $dir($stops, $segments), 'vuelta' => $dir(array_reverse($stops), [])];
}

// --- Esquema ---

it('permite un solo predeterminado por par', function () {
    $row = fn ($name, $to) => [
        'name' => $name, 'origin_stop_id' => $this->a->id, 'destination_stop_id' => $to->id, 'is_default' => true,
    ];
    Segment::create($row('uno', $this->b));
    Segment::create($row('otro par', $this->c));

    expect(fn () => Segment::create($row('dos', $this->b)))->toThrow(QueryException::class);
});

it('no admite dos vínculos en el mismo orden de una ruta', function () {
    $segment = sgMake($this, $this->a, $this->b);
    $route = Line::create(['name' => 'Z', 'direction' => 'ida', 'color' => '000', 'active' => true])->route()->create(['distance_km' => 1]);
    $link = ['route_id' => $route->id, 'segment_id' => $segment->id, 'order' => 1];
    DB::table('route_segment')->insert($link);

    expect(fn () => DB::table('route_segment')->insert($link))->toThrow(QueryException::class);
});

// --- CRUD ---

it('crea, edita y elimina un tramo, con la distancia calculada en el servidor', function () {
    $segment = sgMake($this, $this->a, $this->b, ['distance_km' => 999]);

    expect((float) $segment->distance_km)->toBe(Geo::distanceKm($segment->polyline()))
        ->and($segment->polyline())->toBe([sgPoint($this->a), ...sgWays($this->a, $this->b), sgPoint($this->b)])
        ->and($segment->polyline(true)[0])->toBe(sgPoint($this->b));

    $this->put("/segments/{$segment->id}", sgData($this->a, $this->c, ['name' => $segment->name]))->assertSessionHasNoErrors();
    expect($segment->fresh()->destination_stop_id)->toBe($this->c->id)
        ->and($segment->waypoints()->count())->toBe(3);

    $this->delete("/segments/{$segment->id}")->assertSessionHasNoErrors();
    expect(Segment::count())->toBe(0)->and(DB::table('waypoints')->count())->toBe(0);
});

it('valida los datos del tramo', function (Closure $over, string $field) {
    $data = array_merge(sgData($this->a, $this->b), $over->call($this));

    $this->actingAs($this->admin)->post('/segments', $data)->assertSessionHasErrors($field);
    expect(Segment::count())->toBe(0);
})->with([
    'origen = destino' => [fn () => ['destination_stop_id' => $this->a->id], 'destination_stop_id'],
        '499 puntos' => [fn () => ['waypoints' => array_fill(0, 499, ['lat' => -19.5, 'lng' => -65.7])], 'waypoints'],
    'fuera de Bolivia' => [fn () => ['waypoints' => [['lat' => 10, 'lng' => -65.7]]], 'waypoints.0.lat'],
    'parada inexistente' => [fn () => ['origin_stop_id' => 999999], 'origin_stop_id'],
    'predeterminado no disponible' => [fn () => ['is_default' => true, 'available' => false], 'is_default'],
]);

it('no repite nombres aunque cambien tildes o mayúsculas', function () {
    sgMake($this, $this->a, $this->b, ['name' => 'Estación Sur']);

    $this->post('/segments', sgData($this->a, $this->c, ['name' => '  estacion   sur ']))->assertSessionHasErrors('name');
});

it('al marcar un predeterminado desmarca el anterior del par', function () {
    $first = sgMake($this, $this->a, $this->b, ['name' => 'uno', 'is_default' => true]);
    $second = sgMake($this, $this->a, $this->b, ['name' => 'dos', 'is_default' => true]);

    expect($first->fresh()->is_default)->toBeFalse()->and($second->fresh()->is_default)->toBeTrue();
});

it('lista, filtra y muestra el detalle', function () {
    $segment = sgMake($this, $this->a, $this->b);
    sgMake($this, $this->b, $this->c);

    $this->get('/segments?origin='.$this->a->id)->assertInertia(fn (Assert $page) => $page
        ->component('Segments/Index')->has('segments.data', 1)->where('segments.data.0.uses', 0));
    $this->get('/segments?q=parada c')->assertInertia(fn (Assert $page) => $page->has('segments.data', 1));
    $this->getJson("/segments/{$segment->id}")->assertOk()->assertJsonCount(5, 'points')->assertJsonPath('lines', []);
});

// --- Permisos ---

it('aplica los permisos por acción', function (string $role) {
    $segment = sgMake($this, $this->a, $this->b);
    $this->actingAs(User::factory()->create()->assignRole($role));
    $lookup = "/segments/lookup?from={$this->a->id}&to={$this->b->id}";
    $view = $role === 'secretary' ? 200 : 403;

    expect($this->get('/segments')->status())->toBe($view)
        ->and($this->getJson($lookup)->status())->toBe($view);
    $this->post('/segments', sgData($this->a, $this->c))->assertForbidden();
    $this->put("/segments/{$segment->id}", sgData($this->a, $this->c))->assertForbidden();
    $this->delete("/segments/{$segment->id}")->assertForbidden();
    $this->delete("/stops/{$this->c->id}")->assertForbidden();
})->with(['secretary', 'manager', 'member']);

// --- Consulta del editor ---

it('devuelve exactos antes que invertidos, el predeterminado primero y sin los no disponibles', function () {
    sgMake($this, $this->a, $this->b, ['name' => 'normal']);
    sgMake($this, $this->a, $this->b, ['name' => 'favorito', 'is_default' => true]);
    sgMake($this, $this->a, $this->b, ['name' => 'oculto', 'available' => false]);
    sgMake($this, $this->b, $this->a, ['name' => 'regreso']);

    $this->a->update(['latitude' => -19.6]);
    $result = $this->getJson("/segments/lookup?from={$this->a->id}&to={$this->b->id}")->assertOk()->json();

    expect(array_column($result, 'name'))->toBe(['favorito', 'normal', 'regreso'])
        ->and(array_column($result, 'reversed'))->toBe([false, false, true])
        ->and($result[0]['points'][0]['lat'])->toBe(-19.6)
        ->and($result[2]['points'][0]['lat'])->toBe(-19.6)
        ->and($result[2]['points'][4]['lat'])->toEqual((float) $this->b->latitude);
});

it('valida la consulta y devuelve vacío sin candidatos', function () {
    $this->actingAs($this->admin)->getJson("/segments/lookup?from={$this->a->id}&to={$this->a->id}")->assertStatus(422);
    $this->getJson("/segments/lookup?from={$this->a->id}&to={$this->c->id}")->assertOk()->assertExactJson([]);
});

// --- Líneas ---

it('guarda, reemplaza y muestra los vínculos de la línea, y borrar el tramo no cambia el trazo', function () {
    $ab = sgMake($this, $this->a, $this->b);
    $cb = sgMake($this, $this->c, $this->b);
    $stops = [$this->a, $this->b, $this->c];
    $links = [
        ['order' => 1, 'segment_id' => $ab->id, 'reversed' => false],
        ['order' => 2, 'segment_id' => $cb->id, 'reversed' => true],
    ];

    $this->post('/lines', sgLine($stops, $links))->assertSessionHasNoErrors();
    $ida = Line::where('direction', 'ida')->sole();

    expect(LineBuilder::segmentLinks($ida->route))->toBe($links);
    $this->get('/lines')->assertInertia(fn (Assert $page) => $page->where('lines.data.0.directions.ida.segments', $links));

    $bc = sgMake($this, $this->b, $this->c);
    $changed = [$links[0], ['order' => 2, 'segment_id' => $bc->id, 'reversed' => false]];
    $this->put("/lines/{$ida->id}", sgLine($stops, $changed))->assertSessionHasNoErrors();
    expect(LineBuilder::segmentLinks($ida->route()->first()))->toBe($changed);

    $path = $ida->route()->first()->path;
    $this->delete("/segments/{$ab->id}");

    expect($ida->route()->first()->path)->toBe($path)
        ->and(DB::table('route_segment')->where('segment_id', $ab->id)->count())->toBe(0);
});

it('rechaza un vínculo que no corresponde a las paradas', function (int $order, bool $reversed) {
    $ab = sgMake($this, $this->a, $this->b);

    $this->post('/lines', sgLine([$this->a, $this->b, $this->c], [['order' => $order, 'segment_id' => $ab->id, 'reversed' => $reversed]]))
        ->assertSessionHasErrors('ida.segments');

    expect(Line::count())->toBe(0);
})->with([[2, false], [1, true], [3, false]]);

it('createReversedPartner copia los vínculos invertidos', function () {
    $ab = sgMake($this, $this->a, $this->b);
    $line = Line::create(['name' => 'R', 'direction' => 'ida', 'color' => '000', 'active' => true]);
    $stops = array_map(fn ($s) => ['id' => $s->id, 'inBanner' => true], [$this->a, $this->b, $this->c]);
    LineBuilder::saveDirection($line, array_map('sgPoint', [$this->a, $this->b, $this->c]), $stops, [
        ['order' => 1, 'segment_id' => $ab->id, 'reversed' => false],
    ]);

    $partner = LineBuilder::createReversedPartner($line->fresh());

    expect(LineBuilder::segmentLinks($partner->route))->toBe([['order' => 2, 'segment_id' => $ab->id, 'reversed' => true]]);
});

// --- Paradas ---

it('no elimina una parada usada por un tramo; sí una libre', function () {
    sgMake($this, $this->a, $this->b);
    sgMake($this, $this->b, $this->a, ['name' => 'vuelta']);

    $this->delete("/stops/{$this->a->id}")
        ->assertSessionHasErrors(['stop' => 'No se puede eliminar: es origen o destino de 2 tramo(s).']);
    $this->delete("/stops/{$this->c->id}")->assertSessionHasNoErrors();

    expect(Stop::pluck('id')->all())->toBe([$this->a->id, $this->b->id]);
});

// --- Extracción ---

it('extrae tramos de las líneas de forma idempotente', function () {
    $payload = sgLine([$this->a, $this->b, $this->c], [['order' => 9]], dense: true);
    $payload['vuelta']['segments'] = [];
    sgLegacy($payload);
    Segment::query()->delete();

    $this->artisan('segments:extract', ['--dry-run' => true])->expectsOutputToContain('Tramos nuevos: 4')->assertSuccessful();
    expect(Segment::count())->toBe(0);

    $this->artisan('segments:extract')->assertSuccessful();
    $this->artisan('segments:extract')->expectsOutputToContain('Tramos nuevos: 0. Vínculos con rutas: 0.')->assertSuccessful();

    expect(Segment::count())->toBe(4)
        ->and(Segment::where('is_default', true)->count())->toBe(4)
        ->and(DB::table('route_segment')->count())->toBe(4);
});

it('no extrae tramos con menos de 3 puntos intermedios', function () {
    sgLegacy(sgLine([$this->a, $this->b, $this->c], [['order' => 9]]));
    Segment::query()->delete();

    $this->artisan('segments:extract')->expectsOutputToContain('Tramos nuevos: 0.')->assertSuccessful();
    expect(Segment::count())->toBe(0);
});

// --- Mínimo de puntos de paso ---

it('exige al menos 3 puntos de paso al crear y al editar', function (int $count) {
    $data = sgData($this->a, $this->b, ['waypoints' => array_slice(sgWays($this->a, $this->b), 0, $count)]);
    $message = 'Un tramo necesita al menos 3 puntos de paso entre las paradas. Dibuja la ruta en el mapa.';

    $this->actingAs($this->admin)->post('/segments', $data)->assertSessionHasErrors(['waypoints' => $message]);
    expect(Segment::count())->toBe(0);

    $segment = sgMake($this, $this->a, $this->c);
    $this->put("/segments/{$segment->id}", $data)->assertSessionHasErrors(['waypoints' => $message]);
    expect($segment->waypoints()->count())->toBe(3);
})->with([0, 1, 2]);

it('admite hasta 498 puntos de paso', function () {
    sgMake($this, $this->a, $this->b, ['waypoints' => array_fill(0, 498, sgMid($this->a, $this->b))]);

    expect(DB::table('waypoints')->count())->toBe(498);
});

it('los puntos de paso no se vuelven paradas', function () {
    sgMake($this, $this->a, $this->b);

    expect(Stop::count())->toBe(3);
    $this->get('/lines')->assertInertia(fn (Assert $page) => $page->has('availableStops', 3));
});

it('sigue ofreciendo un tramo antiguo con un solo punto de paso', function () {
    $old = Segment::create(['name' => 'viejo', 'origin_stop_id' => $this->a->id, 'destination_stop_id' => $this->b->id]);
    $old->waypoints()->create(['position' => 1, 'latitude' => -19.58, 'longitude' => -65.75]);

    $this->actingAs($this->admin)->getJson("/segments/lookup?from={$this->a->id}&to={$this->b->id}")
        ->assertOk()->assertJsonPath('0.name', 'viejo')->assertJsonCount(3, '0.points');
    $this->get('/segments')->assertInertia(fn (Assert $page) => $page->where('minWaypoints', 3));
});

// --- Las líneas solo se trazan con tramos registrados ---

it('exige un tramo vinculado en cada par de paradas de cada sentido', function (string $dir, string $label) {
    $payload = sgLine([$this->a, $this->b, $this->c]);
    $payload[$dir]['segments'] = array_slice($payload[$dir]['segments'], 1);
    $stops = $dir === 'ida' ? [$this->a, $this->b] : [$this->c, $this->b];

    $this->actingAs($this->admin)->post('/lines', $payload)->assertSessionHasErrors([
        "$dir.segments" => "Falta elegir el tramo registrado entre «{$stops[0]->name}» y «{$stops[1]->name}» en $label.",
    ]);
    expect(Line::count())->toBe(0);

    unset($payload[$dir]['segments']);
    $this->post('/lines', $payload)->assertSessionHasErrors("$dir.segments");
})->with([['ida', 'la ida'], ['vuelta', 'la vuelta']]);

it('al editar exige los vínculos solo si llegan trazo y paradas', function () {
    $payload = sgLine([$this->a, $this->b, $this->c]);
    $this->actingAs($this->admin)->post('/lines', $payload)->assertSessionHasNoErrors();
    $ida = Line::where('direction', 'ida')->sole();

    $this->put("/lines/{$ida->id}", ['name' => 'OTRA'])->assertSessionHasNoErrors();

    $payload['ida']['segments'] = [$payload['ida']['segments'][0]];
    $this->put("/lines/{$ida->id}", ['name' => 'OTRA', 'ida' => $payload['ida']])->assertSessionHasErrors('ida.segments');
    expect(LineBuilder::segmentLinks($ida->route()->first()))->toHaveCount(2);
});

it('devuelve las paradas alcanzables con un tramo disponible', function () {
    sgMake($this, $this->a, $this->b);
    sgMake($this, $this->c, $this->a, ['available' => false]);

    $this->getJson("/segments/next?from={$this->a->id}")->assertExactJson([$this->b->id]);
    $this->getJson("/segments/next?from={$this->b->id}")->assertExactJson([$this->a->id]);
    $this->actingAs(User::factory()->create()->assignRole('member'))->getJson("/segments/next?from={$this->a->id}")->assertForbidden();
});

it('lines:check-routes informa los pares sin tramo', function () {
    sgLegacy(sgLine([$this->a, $this->b, $this->c], [['order' => 9]]) );

    $this->artisan('lines:check-routes')->expectsOutputToContain('sin tramo: Parada A → Parada B')->assertExitCode(0);
});
