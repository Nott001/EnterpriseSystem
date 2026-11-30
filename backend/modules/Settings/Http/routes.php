<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Settings\Http\CompanyLogoController;
use Modules\Settings\Http\PrivacyNoticeController;
use Modules\Settings\Http\SettingsController;

/*
| Settings (spec 06 §4), mounted under /api/v1 with the api.v1 middleware group. GET /company/logo and
| GET /privacy/notice are public (config api.public_routes).
*/
Route::name('settings.')->group(function (): void {
    Route::get('settings/schema', [SettingsController::class, 'schema'])->middleware('permission:settings.read')->name('schema');
    Route::post('settings/company/logo', [CompanyLogoController::class, 'store'])
        ->middleware(['permission:settings.manage', 'reauth', 'throttle:uploads'])->name('logo.store');
    Route::get('settings/{group}', [SettingsController::class, 'show'])->middleware('permission:settings.read')->name('show');
    Route::patch('settings/{group}', [SettingsController::class, 'update'])->middleware(['permission:settings.manage', 'reauth'])->name('update');

    Route::get('company/logo', [CompanyLogoController::class, 'show'])->name('logo.show');

    Route::get('privacy/notice', [PrivacyNoticeController::class, 'show'])->name('privacy_notice.show');
    Route::post('privacy/notices', [PrivacyNoticeController::class, 'store'])
        ->middleware(['permission:settings.manage', 'reauth'])->name('privacy_notice.store');
});
