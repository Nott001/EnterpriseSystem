<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reporting\Http\DashboardController;
use Modules\Reporting\Http\EmployeeReportsController;

// The admin dashboard (spec 06 §2): widgets filtered by the caller's permissions.
Route::get('dashboard', DashboardController::class)->middleware('permission:dashboard.view')->name('reporting.dashboard');

// Reports (spec 11 §6). Every list carries meta.totals over the whole filtered set.
Route::prefix('reports')->name('reports.')->group(function (): void {
    Route::middleware('permission:reports.employees')->prefix('employees')->name('employees.')->group(function (): void {
        Route::get('list', [EmployeeReportsController::class, 'list'])->name('list');
        Route::get('headcount', [EmployeeReportsController::class, 'headcount'])->name('headcount');
    });
});
