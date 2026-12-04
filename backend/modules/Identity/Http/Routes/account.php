<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Account\AccountController;

// My Account (spec 05 §5). EnforceAuthStage limits restricted sessions to the password and MFA set-up routes.
Route::prefix('me')->middleware('permission:self.profile')->name('identity.me.')->group(function (): void {
    // Checks the current password, so it gets the same tight limit as step-up re-authentication.
    Route::post('password', [AccountController::class, 'changePassword'])->middleware('throttle:mfa')->name('password');
    Route::post('mfa/setup', [AccountController::class, 'setupMfa'])->name('mfa.setup');
    Route::post('mfa/confirm', [AccountController::class, 'confirmMfa'])->name('mfa.confirm');
    Route::delete('mfa', [AccountController::class, 'disableMfa'])->middleware('reauth')->name('mfa.disable');
    Route::post('mfa/recovery-codes', [AccountController::class, 'regenerateRecoveryCodes'])->middleware('reauth')->name('mfa.recovery_codes');
    Route::get('sessions', [AccountController::class, 'sessions'])->name('sessions.index');
    Route::delete('sessions/{id}', [AccountController::class, 'revokeSession'])->name('sessions.destroy');
    // Own display name and profile picture (ADR 043).
    Route::get('profile', [AccountController::class, 'profile'])->name('profile.show');
    Route::patch('profile', [AccountController::class, 'updateProfile'])->name('profile.update');
    Route::get('avatar', [AccountController::class, 'avatar'])->name('avatar.show');
    Route::post('avatar', [AccountController::class, 'uploadAvatar'])->middleware('throttle:uploads')->name('avatar.store');
    Route::delete('avatar', [AccountController::class, 'removeAvatar'])->name('avatar.destroy');
    Route::get('security-activity', [AccountController::class, 'securityActivity'])->name('security_activity');
});
