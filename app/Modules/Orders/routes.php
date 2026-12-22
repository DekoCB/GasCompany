<?php

use App\Modules\Orders\Controllers\OrderController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('pedidos', [OrderController::class, 'index'])->middleware('permission:orders.view')->name('orders.index');
    Route::get('pedidos/crear', [OrderController::class, 'create'])->middleware('permission:orders.create')->name('orders.create');
    Route::post('pedidos', [OrderController::class, 'store'])->middleware('permission:orders.create')->name('orders.store');
    Route::get('pedidos/{order}', [OrderController::class, 'show'])->middleware('permission:orders.view')->name('orders.show');
    Route::post('pedidos/{order}/cobrar', [OrderController::class, 'charge'])->middleware('permission:orders.charge')->name('orders.charge');
    Route::post('pedidos/{order}/anular', [OrderController::class, 'cancel'])->middleware('permission:orders.annul')->name('orders.cancel');
});
