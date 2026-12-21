<?php

use App\Modules\Payables\Controllers\PayableController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('cuentas-por-pagar', [PayableController::class, 'index'])->middleware('permission:payables.view')->name('payables.index');
    Route::post('cuentas-por-pagar/{purchase}/pagos', [PayableController::class, 'store'])->middleware('permission:payables.create')->name('payables.pay');
    Route::post('pagos-proveedor/{payment}/anular', [PayableController::class, 'annul'])->middleware('permission:payables.annul')->name('payables.annul');
});
