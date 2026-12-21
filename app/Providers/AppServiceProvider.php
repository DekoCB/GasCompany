<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Audit\Listeners\RecordAuthenticationActivity;
use App\Modules\Users\Policies\UserPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // En desarrollo y pruebas: detecta lazy loading, atributos inexistentes y
        // asignaciones masivas descartadas en silencio. En producción no interrumpe.
        Model::shouldBeStrict(! $this->app->isProduction());

        // El superadministrador tiene acceso total. Devolver null (no false)
        // para los demás deja que decidan los permisos y políticas normales.
        Gate::before(fn (User $user) => $user->isSuperadmin() ? true : null);

        Gate::policy(User::class, UserPolicy::class);

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->mixedCase()->numbers()->uncompromised()
            : Password::min(10)->letters()->mixedCase()->numbers());

        Event::subscribe(RecordAuthenticationActivity::class);
    }
}
