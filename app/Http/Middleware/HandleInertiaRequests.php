<?php

namespace App\Http\Middleware;

use App\Shared\Enums\RoleName;
use App\Shared\Support\ModuleRegistry;
use App\Models\SystemParameter;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * Plantilla raíz cargada en la primera visita.
     *
     * @var string
     */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Props compartidas con todas las páginas.
     *
     * Los permisos enviados al navegador sirven SOLO para mostrar u ocultar
     * elementos de la interfaz. La autorización real se valida en el backend.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'roles' => $user->getRoleNames()
                        ->map(fn (string $name) => RoleName::tryFrom($name)?->label() ?? $name)
                        ->values(),
                ] : null,
                'permissions' => fn () => $user
                    ? ($user->isSuperadmin()
                        ? ModuleRegistry::permissionNames()
                        : $user->getAllPermissions()->pluck('name')->values())
                    : [],
            ],
            'currency' => fn () => ['usd_rate' => (float) SystemParameter::value('currency.usd_rate', 3.75)],
            'navigation' => fn () => $user ? ModuleRegistry::navigationFor($user) : [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
