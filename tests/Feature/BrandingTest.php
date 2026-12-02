<?php

it('el login usa el nombre del sindicato y sus íconos, sin texto de Laravel', function () {
    config(['app.name' => 'Sindicato 16 de Noviembre']);

    $html = $this->get('/login')->assertOk()->getContent();
    // Texto visible: sin scripts ni etiquetas.
    $visible = strip_tags(preg_replace('#<script\b.*?</script>#is', '', $html));

    expect($html)->toContain('<title inertia>Sindicato 16 de Noviembre</title>')
        ->toContain('href="/favicon.ico"')->toContain('href="/favicon.svg"')->toContain('href="/apple-touch-icon.png"')
        ->and($visible)->not->toContain('Laravel');
});

// El HTML del servidor no incluye el <img>: lo dibuja Vue. Por eso se comprueba el código fuente.
it('el login muestra logo-sindicato.svg a través de GuestLayout y ApplicationLogo', function () {
    expect(file_get_contents(resource_path('js/Pages/Auth/Login.vue')))->toContain('<GuestLayout>')
        ->and(file_get_contents(resource_path('js/Layouts/GuestLayout.vue')))->toContain('<ApplicationLogo')
        ->and(file_get_contents(resource_path('js/Components/ApplicationLogo.vue')))->toContain('/images/logo-sindicato.svg');
});

it('los archivos de marca existen y no están vacíos', function (string $file) {
    expect(is_file(public_path($file)))->toBeTrue()->and(filesize(public_path($file)))->toBeGreaterThan(0);
})->with(['favicon.ico', 'favicon.svg', 'apple-touch-icon.png', 'images/logo-sindicato.svg', 'images/logo-sindicato.png']);
