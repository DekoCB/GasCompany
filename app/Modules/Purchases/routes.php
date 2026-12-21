<?php

use App\Modules\Purchases\Controllers\PurchaseController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('compras', [PurchaseController::class, 'index'])->middleware('permission:purchases.view')->name('purchases.index');
    Route::get('compras/crear', [PurchaseController::class, 'create'])->middleware('permission:purchases.create')->name('purchases.create');
    Route::post('compras', [PurchaseController::class, 'store'])->middleware('permission:purchases.create')->name('purchases.store');
    Route::get('compras/{purchase}', [PurchaseController::class, 'show'])->middleware('permission:purchases.view')->name('purchases.show');
    Route::get('compras/{purchase}/editar', [PurchaseController::class, 'edit'])->middleware('permission:purchases.edit')->name('purchases.edit');
    Route::put('compras/{purchase}', [PurchaseController::class, 'update'])->middleware('permission:purchases.edit')->name('purchases.update');
    Route::post('compras/{purchase}/recibir', [PurchaseController::class, 'receive'])->middleware('permission:purchases.approve')->name('purchases.receive');
    Route::post('compras/{purchase}/anular', [PurchaseController::class, 'annul'])->middleware('permission:purchases.annul')->name('purchases.annul');
});
