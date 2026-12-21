<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas globales
|--------------------------------------------------------------------------
| Las rutas de cada módulo viven en app/Modules/<Modulo>/routes.php y las
| carga App\Providers\ModuleServiceProvider solo si el módulo está habilitado.
*/

// Sistema interno: no hay página pública. La raíz lleva al panel (o al login).
Route::redirect('/', '/dashboard')->name('home');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
require app_path('Shared/Http/routes.php');
