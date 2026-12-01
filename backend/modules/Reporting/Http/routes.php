<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reporting\Http\DashboardController;

// The admin dashboard (spec 06 §2): widgets filtered by the caller's permissions.
Route::get('dashboard', DashboardController::class)->middleware('permission:dashboard.view')->name('reporting.dashboard');
