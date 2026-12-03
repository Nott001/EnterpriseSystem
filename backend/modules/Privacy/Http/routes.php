<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Privacy\Http\LegalHoldsController;
use Modules\Privacy\Http\PrivacyAcknowledgmentController;
use Modules\Privacy\Http\RetentionDryRunController;
use Modules\Privacy\Http\RetentionRulesController;

// The signed-in user's privacy notice acknowledgment (spec 06, ADR 026 items 13 and 14).
Route::prefix('me/privacy-acknowledgment')->middleware('permission:self.profile')->name('privacy.acknowledgment.')->group(function (): void {
    Route::get('/', [PrivacyAcknowledgmentController::class, 'show'])->name('show');
    Route::post('/', [PrivacyAcknowledgmentController::class, 'store'])->name('store');
});

$ulid = '[0-7][0-9A-HJKMNP-TV-Z]{25}';

Route::prefix('privacy')->middleware('permission:privacy.manage')->name('privacy.')->group(function () use ($ulid): void {
    Route::get('retention-rules', [RetentionRulesController::class, 'index'])->name('retention_rules.index');
    Route::put('retention-rules', [RetentionRulesController::class, 'update'])->middleware('reauth')->name('retention_rules.update');
    Route::post('retention/dry-run', RetentionDryRunController::class)->name('retention.dry_run');

    Route::get('legal-holds', [LegalHoldsController::class, 'index'])->name('legal_holds.index');
    Route::post('legal-holds', [LegalHoldsController::class, 'store'])->name('legal_holds.store');
    Route::post('legal-holds/{hold}/release', [LegalHoldsController::class, 'release'])
        ->where('hold', $ulid)->middleware('reauth')->name('legal_holds.release');
});
