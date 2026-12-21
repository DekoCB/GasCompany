<?php

use App\Modules\Notifications\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('notificaciones', [NotificationController::class, 'index'])->middleware('permission:notifications.view')->name('notifications.index');
    Route::post('notificaciones/enviar', [NotificationController::class, 'send'])->middleware('permission:notifications.create')->name('notifications.send');
});
