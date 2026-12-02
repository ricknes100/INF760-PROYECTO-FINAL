<?php

use App\Models\User;

it('la raíz lleva directamente al login', function () {
    $this->get('/')->assertRedirect('/login');
    $this->get('/login')->assertOk();
});

it('con sesión iniciada la raíz termina en el panel', function () {
    $this->seed(\Database\Seeders\RolePermissionSeeder::class);

    $this->actingAs(User::factory()->create()->assignRole('secretary'))->followingRedirects()->get('/')
        ->assertInertia(fn ($page) => $page->component('Dashboard'));
});
