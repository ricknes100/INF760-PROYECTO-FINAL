<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Cuenta de usuario de un afiliado (formulario e importación). La contraseña es aleatoria,
 * nunca se guarda ni se muestra en claro; el afiliado define la suya con "Olvidé mi contraseña".
 * No existe ninguna contraseña fija, en ningún entorno.
 */
class MemberAccounts
{
    public static function createUser(string $name, string $email): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            // 40 caracteres aleatorios que nadie conoce: el costo de bcrypt no aporta seguridad,
            // y con el costo normal importar 2000 afiliados tardaría minutos.
            'password' => Hash::make(Str::password(40), ['rounds' => 4]),
        ]);

        $user->assignRole('member');

        return $user;
    }
}
