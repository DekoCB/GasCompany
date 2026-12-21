<?php

use App\Modules\Reports\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('reportes', [ReportController::class, 'index'])->middleware('permission:reports.view')->name('reports.index');
    Route::get('reportes/exportar', [ReportController::class, 'export'])->middleware('permission:reports.export')->name('reports.export');
});
