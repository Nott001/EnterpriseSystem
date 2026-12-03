<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Users\RolesController;
use Modules\Identity\Http\Users\UsersController;
use Modules\Identity\Http\Users\ViewAsController;

// User administration (spec 05 §5). Privileged grants are checked again in the domain (RoleGrantRules).
Route::name('identity.')->group(function (): void {
    Route::get('roles', [RolesController::class, 'index'])->middleware('permission:users.read')->name('roles.index');

    Route::prefix('users')->name('users.')->group(function (): void {
        Route::get('/', [UsersController::class, 'index'])->middleware('permission:users.read')->name('index');
        Route::post('/', [UsersController::class, 'store'])->middleware('permission:users.manage')->name('store');

        Route::prefix('{id}')->where(['id' => '[0-9A-HJKMNP-TV-Z]{26}'])->group(function (): void {
            Route::get('/', [UsersController::class, 'show'])->middleware('permission:users.read')->name('show');
            Route::patch('/', [UsersController::class, 'update'])->middleware('permission:users.manage')->name('update');
            Route::put('roles', [UsersController::class, 'setRoles'])->middleware(['permission:users.manage', 'reauth'])->name('roles');
            Route::post('disable', [UsersController::class, 'disable'])->middleware('permission:users.manage')->name('disable');
            Route::post('enable', [UsersController::class, 'enable'])->middleware('permission:users.manage')->name('enable');
            Route::post('unlock', [UsersController::class, 'unlock'])->middleware('permission:users.manage')->name('unlock');
            Route::post('reset-mfa', [UsersController::class, 'resetMfa'])->middleware(['permission:users.manage', 'reauth'])->name('reset_mfa');
            Route::post('force-password-reset', [UsersController::class, 'forcePasswordReset'])->middleware('permission:users.manage')->name('force_password_reset');
            Route::post('one-time-password', [UsersController::class, 'oneTimePassword'])->middleware(['permission:users.manage', 'reauth'])->name('one_time_password');
            Route::post('revoke-sessions', [UsersController::class, 'revokeSessions'])->middleware('permission:users.manage')->name('revoke_sessions');
            Route::post('view-as', [ViewAsController::class, 'start'])->middleware(['permission:users.view_as', 'throttle:mfa'])->name('view_as');
        });
    });
});
