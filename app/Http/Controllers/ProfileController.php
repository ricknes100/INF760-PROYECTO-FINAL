<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Perfil propio: SOLO lectura. Nadie cambia sus datos ni elimina su cuenta desde aquí
 * (lo hacen Usuarios y Afiliados); la contraseña se cambia en Auth\PasswordController.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('Profile/Edit', [
            'mustChangePassword' => (bool) $request->user()->must_change_password,
        ]);
    }
}
