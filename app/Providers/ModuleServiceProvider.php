<?php

declare(strict_types=1);

namespace App\Providers;

use App\Shared\Support\ModuleRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Carga los módulos de app/Modules según config/modules.php.
 *
 * Un módulo DESHABILITADO no registra su ServiceProvider ni sus rutas: no
 * existe para la aplicación (sus URLs responden 404). Nota: si se usa
 * `php artisan route:cache`, hay que volver a ejecutarlo al cambiar un
 * interruptor de módulo.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach (ModuleRegistry::enabled() as $module) {
            $provider = $module['provider'] ?? null;

            if (is_string($provider) && class_exists($provider)) {
                $this->app->register($provider);
            }
        }
    }

    public function boot(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        // Varios módulos pueden compartir carpeta (p. ej. usuarios y roles): se carga una sola vez.
        $folders = ModuleRegistry::enabled()->pluck('folder')->unique();

        foreach ($folders as $folder) {
            $routes = app_path("Modules/{$folder}/routes.php");

            if (is_file($routes)) {
                Route::middleware('web')->group($routes);
            }
        }
    }
}
