<?php

use App\Modules\Statistics\Controllers\StatisticsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('estadisticas', [StatisticsController::class, 'index'])->middleware('permission:statistics.view')->name('statistics.index');
});
