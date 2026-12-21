<?php

use App\Modules\Customers\Controllers\CustomerController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('clientes', [CustomerController::class, 'index'])->middleware('permission:customers.view')->name('customers.index');
    Route::get('clientes/crear', [CustomerController::class, 'create'])->middleware('permission:customers.create')->name('customers.create');
    Route::post('clientes', [CustomerController::class, 'store'])->middleware('permission:customers.create')->name('customers.store');
    Route::get('clientes/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->middleware('permission:customers.view')->name('customers.show');
    Route::get('clientes/{customer}/editar', [CustomerController::class, 'edit'])->middleware('permission:customers.edit')->name('customers.edit');
    Route::put('clientes/{customer}', [CustomerController::class, 'update'])->middleware('permission:customers.edit')->name('customers.update');
    Route::patch('clientes/{customer}/estado', [CustomerController::class, 'toggleActive'])->middleware('permission:customers.edit')->name('customers.toggle-active');
});
