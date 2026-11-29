<?php

declare(strict_types=1);

use App\Http\Controllers\Testing\PlatformTestController;
use Illuminate\Support\Facades\Route;

/*
| Testing-only routes under /api/v1/_test. Loaded only when APP_ENV=testing (bootstrap/app.php), and each
| still needs the `test.sample` permission, which no real role has.
*/
Route::middleware('permission:test.sample')->group(function (): void {
    Route::post('/strict', [PlatformTestController::class, 'strict']);
    Route::get('/domain-error', [PlatformTestController::class, 'domainError']);
    Route::get('/boom', [PlatformTestController::class, 'boom']);
    Route::post('/idempotent', [PlatformTestController::class, 'idempotent'])->middleware('idempotent');
    Route::get('/etag', [PlatformTestController::class, 'showEtag']);
    Route::patch('/etag', [PlatformTestController::class, 'updateEtag']);
});
