<?php

use App\Modules\Products\Controllers\CatalogController;
use App\Modules\Products\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // Catálogos de apoyo (antes de las rutas con {product} para evitar choques).
    Route::get('productos/catalogos', [CatalogController::class, 'index'])->middleware('permission:products.view')->name('catalogs.index');
    Route::post('productos/categorias', [CatalogController::class, 'storeCategory'])->middleware('permission:products.edit')->name('categories.store');
    Route::put('productos/categorias/{category}', [CatalogController::class, 'updateCategory'])->middleware('permission:products.edit')->name('categories.update');
    Route::patch('productos/categorias/{category}/estado', [CatalogController::class, 'toggleCategory'])->middleware('permission:products.edit')->name('categories.toggle-active');
    Route::post('productos/unidades', [CatalogController::class, 'storeUnit'])->middleware('permission:products.edit')->name('units.store');
    Route::put('productos/unidades/{unit}', [CatalogController::class, 'updateUnit'])->middleware('permission:products.edit')->name('units.update');
    Route::patch('productos/unidades/{unit}/estado', [CatalogController::class, 'toggleUnit'])->middleware('permission:products.edit')->name('units.toggle-active');

    Route::get('productos', [ProductController::class, 'index'])->middleware('permission:products.view')->name('products.index');
    Route::get('productos/crear', [ProductController::class, 'create'])->middleware('permission:products.create')->name('products.create');
    Route::post('productos', [ProductController::class, 'store'])->middleware('permission:products.create')->name('products.store');
    Route::get('productos/{product}/editar', [ProductController::class, 'edit'])->middleware('permission:products.edit')->name('products.edit');
    Route::put('productos/{product}', [ProductController::class, 'update'])->middleware('permission:products.edit')->name('products.update');
    Route::patch('productos/{product}/estado', [ProductController::class, 'toggleActive'])->middleware('permission:products.edit')->name('products.toggle-active');
});
