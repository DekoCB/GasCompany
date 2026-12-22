<?php

use App\Shared\Http\DocumentController;
use App\Shared\Http\DocumentLookupController;
use App\Shared\Http\ExportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('documentos/consulta', DocumentLookupController::class)
        ->middleware('throttle:30,1')
        ->middleware('permission:customers.create|customers.edit|suppliers.create|suppliers.edit')
        ->name('documents.lookup');
    Route::get('exportar/{list}', ExportController::class)->name('lists.export');
    Route::get('ventas/{sale}/pdf', [DocumentController::class, 'sale'])->middleware('permission:sales.view')->name('sales.pdf');
    Route::get('compras/{purchase}/pdf', [DocumentController::class, 'purchase'])->middleware('permission:purchases.view')->name('purchases.pdf');
    Route::get('cobranzas/{collection}/pdf', [DocumentController::class, 'collection'])->middleware('permission:collections.view')->name('collections.pdf');
});
