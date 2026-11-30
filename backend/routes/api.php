<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

/*
| Platform routes mounted under /api/v1 with the api.v1 middleware group.
| Module routes live in modules/<Module>/Http/routes.php.
*/
Route::get('/health', [HealthController::class, 'show']);
Route::get('/health/ready', [HealthController::class, 'ready']);
