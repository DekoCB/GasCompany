<?php

use App\Modules\AccountStatements\Controllers\StatementController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('estados-de-cuenta', [StatementController::class, 'index'])->middleware('permission:account_statements.view')->name('statements.index');
    Route::get('estados-de-cuenta/exportar', [StatementController::class, 'export'])->middleware('permission:account_statements.export')->name('statements.export');
});
