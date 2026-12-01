<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Sales\Http\AuthorizationsController;
use Modules\Sales\Http\ContextController;
use Modules\Sales\Http\ShiftsController;

/*
| POS selling routes (spec 09 §7, ADR 030), mounted under /api/v1. Every route works on the terminal bound to the
| session; "a|b" in a permission guard means either.
*/
$ulid = '[0-9A-HJKMNP-TV-Z]{26}';
$sell = 'permission:pos.sell';
$operate = 'permission:pos.sell|pos.authorize';

Route::name('pos.')->prefix('pos')->group(function () use ($ulid, $sell, $operate): void {
    Route::get('context', [ContextController::class, 'show'])->middleware($operate)->name('context.show');
    Route::post('context/terminal', [ContextController::class, 'select'])->middleware($operate)->name('context.terminal');

    Route::post('shifts', [ShiftsController::class, 'store'])->middleware($sell)->name('shifts.store');
    Route::get('shifts/current', [ShiftsController::class, 'current'])->middleware($operate)->name('shifts.current');
    Route::prefix('shifts/{shift}')->where(['shift' => $ulid])->name('shifts.')->group(function () use ($sell, $operate): void {
        Route::post('cash-movements', [ShiftsController::class, 'cashMovement'])->middleware($sell)->name('cash-movements');
        Route::post('x-reading', [ShiftsController::class, 'xReading'])->middleware($operate)->name('x-reading');
        Route::post('close', [ShiftsController::class, 'close'])->middleware([$operate, 'reauth', 'idempotent'])->name('close');
    });

    Route::post('authorizations', [AuthorizationsController::class, 'store'])->middleware([$operate, 'throttle:login'])->name('authorizations.store');
});
