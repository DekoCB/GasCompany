<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mientras la cuenta tenga la contraseña inicial/restablecida, solo permite
 * cambiarla o cerrar sesión. Todo lo demás redirige a "Cambiar contraseña".
 */
class EnforcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->must_change_password && ! $request->routeIs('password.edit', 'password.update', 'logout')) {
            return redirect()->route('password.edit', status: 303)
                ->with('error', 'Por seguridad, cambia tu contraseña antes de continuar.');
        }

        return $next($request);
    }
}
