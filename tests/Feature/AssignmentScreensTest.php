<?php

use App\Models\Assignment;
use App\Models\AssignmentGeneration;
use App\Models\User;
use App\Support\AssignmentGenerator;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Helpers/assignments.php';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function assignUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

test('el secretario ve la asignación del día y el historial', function (string $role) {
    makeAssignLines(2);
    $member = makeEligibleMember();
    app(AssignmentGenerator::class)->generate(today());

    $this->actingAs(assignUser($role))->get('/assignments')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Assignments/Index')
            ->where('date', today()->toDateString())
            ->has('assignments', 1)
            ->has('history.data', 1)
            ->has('generations', 1));
})->with(['secretary']);

test('el gerente (Directiva) no tiene assignments.view: no ve la pantalla de asignaciones', function () {
    $this->actingAs(assignUser('manager'))->get('/assignments')->assertForbidden();
});

test('puede consultar una fecha pasada', function () {
    makeAssignLines(2);
    makeEligibleMember();
    app(AssignmentGenerator::class)->generate(Carbon::parse('2026-03-10'));

    $this->actingAs(assignUser('secretary'))->get('/assignments?date=2026-03-10')
        ->assertInertia(fn (Assert $page) => $page->where('date', '2026-03-10')->has('assignments', 1));

    $this->actingAs(assignUser('secretary'))->get('/assignments?date=basura')->assertSessionHasErrors('date');
});

test('el afiliado no accede a la pantalla de asignaciones', function () {
    $this->actingAs(assignUser('member'))->get('/assignments')->assertForbidden();
});

test('solo el admin puede regenerar un día', function (string $role) {
    makeAssignLines(2);
    makeEligibleMember();

    $this->actingAs(assignUser($role))
        ->post('/assignments/regenerate', ['date' => '2026-03-10'])
        ->assertForbidden();

    expect(Assignment::count())->toBe(0);
})->with(['manager', 'secretary', 'member']);

test('el admin regenera un día y queda registrado quién lo hizo', function () {
    makeAssignLines(2);
    makeEligibleMember();
    $admin = assignUser('admin');
    app(AssignmentGenerator::class)->generate(Carbon::parse('2026-03-10'));

    $this->actingAs($admin)
        ->post('/assignments/regenerate', ['date' => '2026-03-10'])
        ->assertRedirect(route('assignments.index', ['date' => '2026-03-10']))
        ->assertSessionHas('success');

    expect(Assignment::where('date', '2026-03-10')->where('status', 'aprobado')->count())->toBe(1)
        ->and(Assignment::where('date', '2026-03-10')->where('status', 'cancelado')->count())->toBe(1)
        ->and(AssignmentGeneration::where('type', 'regeneracion')->value('user_id'))->toBe($admin->id);
});

test('regenerar con fecha inválida o sin datos elegibles devuelve error', function () {
    $admin = assignUser('admin');

    $this->actingAs($admin)->post('/assignments/regenerate', ['date' => 'x'])->assertSessionHasErrors('date');
    $this->actingAs($admin)->post('/assignments/regenerate', ['date' => '2026-03-10'])->assertSessionHasErrors('date');
});

test('"Mi línea de hoy" muestra solo la asignación de hoy del propio afiliado', function () {
    $lines = makeAssignLines(3);
    $mine = makeEligibleMember();
    $other = makeEligibleMember();
    $mine->user->assignRole('member');
    app(AssignmentGenerator::class)->generate(today()->subDay());
    app(AssignmentGenerator::class)->generate(today());

    $todayLine = assignedLineOn($mine, today()->toDateString());

    $this->actingAs($mine->user)->get('/my-line')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Portal/Line')
            ->where('line.id', $todayLine)
            ->where('today', today()->toDateString()));
});

test('"Mi línea de hoy" queda vacía si hoy no hay asignación posible (el respaldo no encuentra con qué generar)', function () {
    makeAssignLines(2);
    $mine = makeEligibleMember('activo', vehicle: false);   // sin vehículo: no es elegible
    $mine->user->assignRole('member');
    app(AssignmentGenerator::class)->generate(today()->subDay());

    $this->actingAs($mine->user)->get('/my-line')
        ->assertInertia(fn (Assert $page) => $page->where('line', null));
});
