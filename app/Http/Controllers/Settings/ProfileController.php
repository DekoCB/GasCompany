<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cuenta personal. No hay eliminación de cuenta: los usuarios solo se
 * desactivan (módulo Usuarios) para conservar la trazabilidad.
 */
class ProfileController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('account/Profile');
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        return to_route('profile.edit')->with('success', 'Datos actualizados.');
    }
}
