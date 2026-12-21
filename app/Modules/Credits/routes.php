<?php

use App\Modules\Credits\Controllers\CreditController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('creditos', [CreditController::class, 'index'])->middleware('permission:credits.view')->name('credits.index');
});
