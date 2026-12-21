<?php

use App\Modules\CashRegister\Controllers\CashController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('caja', [CashController::class, 'index'])->middleware('permission:cash_register.view')->name('cash.index');
    Route::post('caja/abrir', [CashController::class, 'open'])->middleware('permission:cash_register.create')->name('cash.open');
    Route::post('caja/movimientos', [CashController::class, 'movement'])->middleware('permission:cash_register.create')->name('cash.movement');
    Route::post('caja/movimientos/{movement}/anular', [CashController::class, 'annulMovement'])->middleware('permission:cash_register.annul')->name('cash.movement.annul');
    Route::post('caja/cerrar', [CashController::class, 'close'])->middleware('permission:cash_register.create')->name('cash.close');
});
