<?php

use App\Modules\Sales\Controllers\SaleController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('ventas', [SaleController::class, 'index'])->middleware('permission:sales.view')->name('sales.index');
    Route::get('ventas/crear', [SaleController::class, 'create'])->middleware('permission:sales.create')->name('sales.create');
    Route::post('ventas', [SaleController::class, 'store'])->middleware('permission:sales.create')->name('sales.store');
    Route::get('ventas/{sale}', [SaleController::class, 'show'])->middleware('permission:sales.view')->name('sales.show');
    Route::patch('ventas/{sale}/numero', [SaleController::class, 'renumber'])->middleware('permission:sales.edit')->name('sales.renumber');
    Route::post('ventas/{sale}/anular', [SaleController::class, 'annul'])->middleware('permission:sales.annul')->name('sales.annul');
});
