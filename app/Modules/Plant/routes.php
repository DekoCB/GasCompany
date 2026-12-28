<?php

use App\Modules\Plant\Controllers\PlantController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('planta')->group(function () {
    Route::get('reporte-diario', [PlantController::class, 'report'])->middleware('permission:plant.view')->name('plant.report');
    Route::post('cierre', [PlantController::class, 'saveClosing'])->middleware('permission:plant.create')->name('plant.closing');
    Route::get('reporte-diario/exportar', [PlantController::class, 'export'])->middleware('permission:plant.export')->name('plant.export');
    Route::get('compras-glp', [PlantController::class, 'receipts'])->middleware('permission:plant.view')->name('plant.receipts');
    Route::post('compras-glp', [PlantController::class, 'storeReceipt'])->middleware('permission:plant.create')->name('plant.receipts.store');
    Route::post('compras-glp/{receipt}/anular', [PlantController::class, 'annulReceipt'])->middleware('permission:plant.annul')->name('plant.receipts.annul');
    Route::get('kardex-cilindros', [PlantController::class, 'kardex'])->middleware('permission:plant.view')->name('plant.kardex');
});
