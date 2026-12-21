<?php

use App\Modules\Settings\Controllers\CompanySettingController;
use App\Modules\Settings\Controllers\SystemParameterController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('configuracion')->group(function () {
    Route::get('empresa', [CompanySettingController::class, 'edit'])
        ->middleware('permission:settings.view')->name('company.edit');

    Route::put('empresa', [CompanySettingController::class, 'update'])
        ->middleware('permission:settings.configure')->name('company.update');

    Route::get('parametros', [SystemParameterController::class, 'edit'])
        ->middleware('permission:settings.view')->name('parameters.edit');

    Route::put('parametros', [SystemParameterController::class, 'update'])
        ->middleware('permission:settings.configure')->name('parameters.update');
});
