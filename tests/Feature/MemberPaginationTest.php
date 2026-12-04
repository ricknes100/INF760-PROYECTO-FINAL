<?php

use App\Models\Member;
use App\Models\Person;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->secretary = User::factory()->create()->assignRole('secretary');

    // 25 afiliados con la MISMA fecha de afiliación.
    foreach (range(1, 25) as $i) {
        $person = Person::create([
            'ci' => (string) (7000000 + $i), 'name' => 'Zeta', 'first_surname' => "Apellido$i",
            'second_surname' => 'Uno', 'phone' => '70000000',
        ]);
        Member::create([
            'person_id' => $person->ci, 'user_id' => User::factory()->create()->id,
            'birth_date' => '1985-05-05', 'affiliation_date' => '2020-01-01', 'status' => 'activo',
        ]);
    }
});

function mpProps($test, string $query = ''): array
{
    return $test->actingAs($test->secretary)->get('/members'.$query)->assertOk()->viewData('page')['props'];
}

test('las páginas no repiten ni pierden afiliados', function () {
    $pages = array_map(fn ($p) => array_column(mpProps($this, "?page=$p")['members']['data'], 'id'), [1, 2, 3]);

    expect(array_map('count', $pages))->toBe([10, 10, 5])
        ->and(array_merge(...$pages))->toBe(Member::orderByDesc('id')->pluck('id')->all());
});

test('per_page admite 10, 25 y 50; cualquier otro cae a 10', function (string $value, int $expected) {
    $props = mpProps($this, "?per_page=$value");

    expect($props['filters']['per_page'])->toBe($expected)
        ->and($props['members']['data'])->toHaveCount(min($expected, 25))
        ->and($props['perPageOptions'])->toBe([10, 25, 50]);
})->with([['25', 25], ['50', 50], ['7', 10], ['abc', 10]]);

test('una página fuera de rango lleva a la última conservando filtros y mensaje', function () {
    $this->actingAs($this->secretary)->withSession(['success' => 'Hecho', '_flash' => ['old' => [], 'new' => ['success']]])
        ->get('/members?status=activo&per_page=25&page=99')
        ->assertRedirect(route('members.index', ['status' => 'activo', 'per_page' => 25, 'page' => 1]))
        ->assertSessionHas('success', 'Hecho');
});

test('los enlaces conservan búsqueda, estado y tamaño de página', function () {
    // 25 afiliados de 10 en 10: la página 2 tiene anterior y siguiente.
    foreach (['prev_page_url', 'next_page_url'] as $key) {
        $url = mpProps($this, '?search=zeta&status=activo&per_page=10&page=2')['members'][$key];

        expect($url)->toContain('search=zeta')->toContain('status=activo')->toContain('per_page=10');
    }
});

test('editar o registrar un vehículo desde la página 2 vuelve a la página 2', function () {
    $from = route('members.index', ['page' => 2, 'status' => 'activo']);
    $member = Member::firstOrFail();

    $this->actingAs($this->secretary)->from($from)
        ->put("/members/{$member->id}", ['phone' => '71111111', 'email' => 'nuevo@example.com'])
        ->assertRedirect($from)->assertSessionHas('success');

    $this->actingAs($this->secretary)->from($from)
        ->post("/members/{$member->id}/vehicles", ['plate' => '1234ABC', 'brand' => 'Toyota', 'model' => '2015', 'ruat' => 'R1', 'available' => true])
        ->assertRedirect($from)->assertSessionHas('success');
});
