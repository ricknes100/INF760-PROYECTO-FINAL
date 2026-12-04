<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // El control de post_max_size corre al final del grupo web (no como global): así la sesión ya
        // está iniciada y el error de PostTooLargeException puede mostrarse en el formulario.
        $middleware->remove(ValidatePostSize::class);

        $middleware->web(append: [
            \App\Http\Middleware\EnsureUserIsActive::class,        // desconecta cuentas desactivadas
            \App\Http\Middleware\EnsurePasswordIsChanged::class,   // contraseña temporal: solo cambiarla
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            ValidatePostSize::class,
        ]);

        // Aliases de Spatie
        $middleware->alias([
            'role'               => RoleMiddleware::class,
            'permission'         => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Petición mayor que post_max_size: en Inertia, mensaje en el formulario en vez de la página 413.
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            if ($request->header('X-Inertia')) {
                return back()->withErrors(['documents' => 'Los archivos superan el tamaño total que acepta el servidor. Sube menos documentos o más livianos.']);
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
