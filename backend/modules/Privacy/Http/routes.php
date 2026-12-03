<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Privacy\Http\ConsentsController;
use Modules\Privacy\Http\DsarsController;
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

    // Consents and acknowledgments (ADR 037 items 19 and 20).
    Route::get('consents', [ConsentsController::class, 'index'])->name('consents.index');
    Route::get('acknowledgments', [ConsentsController::class, 'acknowledgments'])->name('acknowledgments.index');

    // DSAR register (ADR 037 items 5–12).
    Route::get('dsars', [DsarsController::class, 'index'])->name('dsars.index');
    Route::post('dsars', [DsarsController::class, 'store'])->name('dsars.store');
    Route::prefix('dsars/{dsar}')->where(['dsar' => $ulid])->name('dsars.')->group(function () use ($ulid): void {
        Route::get('/', [DsarsController::class, 'show'])->name('show');
        Route::patch('/', [DsarsController::class, 'update'])->name('update');
        Route::post('verify-identity', [DsarsController::class, 'verify'])->middleware('reauth')->name('verify');
        Route::post('export', [DsarsController::class, 'export'])->middleware(['reauth', 'throttle:exports'])->name('export');
        Route::post('anonymize', [DsarsController::class, 'anonymize'])->middleware(['reauth', 'idempotent'])->name('anonymize');
        Route::post('close', [DsarsController::class, 'close'])->middleware('reauth')->name('close');
        Route::post('attachments', [DsarsController::class, 'attach'])->middleware('throttle:uploads')->name('attachments.store');
        Route::get('attachments/{attachment}', [DsarsController::class, 'attachment'])->where('attachment', $ulid)->name('attachments.show');
    });
});

// Withdrawing a consent sits on the employee (spec 12 §4); HR records it, Privacy owns the record.
Route::post('employees/{employee}/consents/{purpose}/withdraw', [ConsentsController::class, 'withdraw'])
    ->where(['employee' => $ulid, 'purpose' => 'photo'])
    ->middleware('permission:employees.manage')->name('privacy.consents.withdraw');
