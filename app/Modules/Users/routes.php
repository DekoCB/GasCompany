<?php

use App\Modules\Users\Controllers\RoleController;
use App\Modules\Users\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // ---- Usuarios -------------------------------------------------------
    Route::get('usuarios', [UserController::class, 'index'])
        ->middleware('permission:users.view')->name('users.index');

    Route::get('usuarios/crear', [UserController::class, 'create'])
        ->middleware('permission:users.create')->name('users.create');

    Route::post('usuarios', [UserController::class, 'store'])
        ->middleware('permission:users.create')->name('users.store');

    Route::get('usuarios/{user}/editar', [UserController::class, 'edit'])
        ->middleware('permission:users.edit')->name('users.edit');

    Route::put('usuarios/{user}', [UserController::class, 'update'])
        ->middleware('permission:users.edit')->name('users.update');

    Route::patch('usuarios/{user}/estado', [UserController::class, 'toggleActive'])
        ->middleware('permission:users.edit')->name('users.toggle-active');

    // ---- Roles y permisos ----------------------------------------------
    Route::get('roles', [RoleController::class, 'index'])
        ->middleware('permission:roles.view')->name('roles.index');

    Route::get('roles/{role}/editar', [RoleController::class, 'edit'])
        ->middleware('permission:roles.view')->name('roles.edit');

    Route::put('roles/{role}', [RoleController::class, 'update'])
        ->middleware('permission:roles.configure')->name('roles.update');
});
