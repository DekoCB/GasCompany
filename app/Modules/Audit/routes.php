<?php

use App\Modules\Audit\Controllers\ActivityLogController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:audit.view'])->group(function () {
    Route::get('auditoria', [ActivityLogController::class, 'index'])->name('audit.index');
});
