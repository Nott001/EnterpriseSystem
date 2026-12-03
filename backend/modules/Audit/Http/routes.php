<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Audit\Http\AuditLogsController;

// The read-only Audit Log viewer (spec 06 §4). Verify needs step-up re-authentication (AUTH-07); exports go through the Reporting pipeline (ADR 035 item 15).
Route::prefix('audit-logs')->name('audit.logs.')->group(function (): void {
    Route::get('/', [AuditLogsController::class, 'index'])->middleware('permission:audit.read')->name('index');
    Route::post('verify', [AuditLogsController::class, 'verify'])->middleware(['permission:audit.read', 'reauth'])->name('verify');
    Route::get('{id}', [AuditLogsController::class, 'show'])->middleware('permission:audit.read')->name('show');
});
