<?php

namespace App\Http\Middleware;

use App\Support\AccountMessages;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Desconecta, en su siguiente solicitud, a un usuario cuya cuenta fue desactivada con la sesión abierta. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => AccountMessages::INACTIVE], 403);
            }

            return redirect()->route('login')->withErrors(['email' => AccountMessages::INACTIVE]);
        }

        return $next($request);
    }
}
