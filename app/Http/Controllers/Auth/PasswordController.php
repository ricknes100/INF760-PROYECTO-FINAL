<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $forced = $request->user()->must_change_password;

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            // Con una contraseña temporal se exige la política fuerte y que sea distinta de la actual.
            'password' => $forced
                ? ['required', Password::min(10)->letters()->numbers(), 'confirmed', 'different:current_password']
                : ['required', Password::defaults(), 'confirmed'],
        ], [
            'password.different' => 'La nueva contraseña debe ser distinta de la contraseña temporal.',
        ]);

        $request->user()->forceFill([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ])->save();

        return $forced
            ? redirect()->route('dashboard')->with('status', 'password-changed')
            : back();
    }
}
