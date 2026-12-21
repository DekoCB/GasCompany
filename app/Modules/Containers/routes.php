<?php

use App\Modules\Containers\Controllers\ContainerController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('envases', [ContainerController::class, 'index'])->middleware('permission:containers.view')->name('containers.index');
    Route::post('envases', [ContainerController::class, 'store'])->middleware('permission:containers.create')->name('containers.store');
});
