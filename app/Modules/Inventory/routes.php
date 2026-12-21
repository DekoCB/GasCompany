<?php

use App\Modules\Inventory\Controllers\InventoryController;
use App\Modules\Inventory\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('inventario', [InventoryController::class, 'stock'])->middleware('permission:inventory.view')->name('inventory.stock');
    Route::get('inventario/kardex', [InventoryController::class, 'kardex'])->middleware('permission:inventory.view')->name('inventory.kardex');

    Route::get('inventario/ajustes/crear', [InventoryController::class, 'createAdjustment'])->middleware('permission:inventory.create')->name('inventory.adjustments.create');
    Route::post('inventario/ajustes', [InventoryController::class, 'storeAdjustment'])->middleware('permission:inventory.create')->name('inventory.adjustments.store');
    Route::get('inventario/transferencias/crear', [InventoryController::class, 'createTransfer'])->middleware('permission:inventory.create')->name('inventory.transfers.create');
    Route::post('inventario/transferencias', [InventoryController::class, 'storeTransfer'])->middleware('permission:inventory.create')->name('inventory.transfers.store');
    Route::post('inventario/movimientos/{movement}/revertir', [InventoryController::class, 'reverse'])->middleware('permission:inventory.annul')->name('inventory.movements.reverse');

    Route::get('inventario/almacenes', [WarehouseController::class, 'index'])->middleware('permission:inventory.view')->name('warehouses.index');
    Route::post('inventario/almacenes', [WarehouseController::class, 'store'])->middleware('permission:inventory.configure')->name('warehouses.store');
    Route::put('inventario/almacenes/{warehouse}', [WarehouseController::class, 'update'])->middleware('permission:inventory.configure')->name('warehouses.update');
    Route::patch('inventario/almacenes/{warehouse}/estado', [WarehouseController::class, 'toggleActive'])->middleware('permission:inventory.configure')->name('warehouses.toggle-active');
});
