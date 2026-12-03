<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Auth\AuthController;
use Modules\Identity\Http\Users\ViewAsController;

/*
| Sign-in, step-up and password recovery (spec 05 §5). csrf, login, password/forgot and password/reset are
| public (config api.public_routes); mfa/verify needs a pending sign-in; the rest any signed-in user.
*/
Route::prefix('auth')->group(function (): void {
    Route::get('/csrf', [AuthController::class, 'csrf']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/mfa/verify', [AuthController::class, 'verifyMfa'])->middleware(['auth.pending', 'throttle:mfa']);
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('authenticated');
    Route::get('/me', [AuthController::class, 'me'])->middleware('authenticated');
    Route::delete('/view-as', [ViewAsController::class, 'stop'])->middleware('authenticated');
    Route::post('/reauth', [AuthController::class, 'reauth'])->middleware(['authenticated', 'throttle:mfa']);
    Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset');
    Route::post('/password/reset', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');
});
