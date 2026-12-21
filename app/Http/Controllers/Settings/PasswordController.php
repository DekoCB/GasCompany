<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('account/Password', ['forced' => (bool) request()->user()->must_change_password]);
    }

    public function update(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed', 'different:current_password'],
        ]);

        // El cast "hashed" del modelo cifra la contraseña.
        $user = $request->user();
        $user->password = $validated['password'];
        $user->must_change_password = false;
        $user->save();

        $audit->log('auth.password_changed', 'Cambió su contraseña', $request->user());

        return redirect()->route('password.edit')->with('success', 'Contraseña actualizada.');
    }
}
