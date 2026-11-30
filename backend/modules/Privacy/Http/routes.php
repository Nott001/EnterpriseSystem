<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Privacy\Http\PrivacyAcknowledgmentController;

// The signed-in user's privacy notice acknowledgment (spec 06, ADR 026 items 13 and 14).
Route::prefix('me/privacy-acknowledgment')->middleware('permission:self.profile')->name('privacy.acknowledgment.')->group(function (): void {
    Route::get('/', [PrivacyAcknowledgmentController::class, 'show'])->name('show');
    Route::post('/', [PrivacyAcknowledgmentController::class, 'store'])->name('store');
});
