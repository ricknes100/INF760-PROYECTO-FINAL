<?php

// El registro público está deshabilitado (CLAUDE.md): las cuentas las crea
// el administrador o se generan al registrar un afiliado.
test('registration screen is disabled', function () {
    $this->get('/register')->assertNotFound();
});

test('users cannot self-register', function () {
    $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertGuest();
});
