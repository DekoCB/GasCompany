<?php

use App\Modules\Suppliers\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('proveedores', [SupplierController::class, 'index'])->middleware('permission:suppliers.view')->name('suppliers.index');
    Route::get('proveedores/crear', [SupplierController::class, 'create'])->middleware('permission:suppliers.create')->name('suppliers.create');
    Route::post('proveedores', [SupplierController::class, 'store'])->middleware('permission:suppliers.create')->name('suppliers.store');
    Route::get('proveedores/{supplier}', [SupplierController::class, 'show'])->whereNumber('supplier')->middleware('permission:suppliers.view')->name('suppliers.show');
    Route::get('proveedores/{supplier}/editar', [SupplierController::class, 'edit'])->middleware('permission:suppliers.edit')->name('suppliers.edit');
    Route::put('proveedores/{supplier}', [SupplierController::class, 'update'])->middleware('permission:suppliers.edit')->name('suppliers.update');
    Route::patch('proveedores/{supplier}/estado', [SupplierController::class, 'toggleActive'])->middleware('permission:suppliers.edit')->name('suppliers.toggle-active');
});
