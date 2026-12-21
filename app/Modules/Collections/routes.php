<?php

use App\Modules\Collections\Controllers\CollectionController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('cobranzas', [CollectionController::class, 'index'])->middleware('permission:collections.view')->name('collections.index');
    Route::get('cobranzas/crear', [CollectionController::class, 'create'])->middleware('permission:collections.create')->name('collections.create');
    Route::post('cobranzas', [CollectionController::class, 'store'])->middleware('permission:collections.create')->name('collections.store');
    Route::post('cobranzas/{collection}/anular', [CollectionController::class, 'annul'])->middleware('permission:collections.annul')->name('collections.annul');
});
