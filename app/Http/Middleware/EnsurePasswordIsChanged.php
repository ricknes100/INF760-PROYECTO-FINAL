<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Con una contraseña temporal (must_change_password) el usuario solo puede ver su perfil,
 * guardar la nueva contraseña y cerrar sesión; todo lo demás lo redirige al perfil.
 */
class EnsurePasswordIsChanged
{
    /** Rutas permitidas mientras la contraseña es temporal. */
    private const ALLOWED = ['profile.edit', 'password.update', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password && ! $request->routeIs(...self::ALLOWED)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Debes cambiar tu contraseña para continuar.'], 403);
            }

            return redirect()->route('profile.edit')->with('status', 'password-change-required');
        }

        return $next($request);
    }
}
