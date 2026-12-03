<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Reporting\Application\Reports\SalesReports;
use Modules\Reporting\Http\AccessReviewsController;
use Modules\Reporting\Http\DashboardController;
use Modules\Reporting\Http\EmployeeReportsController;
use Modules\Reporting\Http\ExportsController;
use Modules\Reporting\Http\PayrollReportsController;
use Modules\Reporting\Http\SalesReportsController;

// The admin dashboard (spec 06 §2): widgets filtered by the caller's permissions.
Route::get('dashboard', DashboardController::class)->middleware('permission:dashboard.view')->name('reporting.dashboard');

// Reports (spec 11 §6). Every list carries meta.totals over the whole filtered set.
Route::prefix('reports')->name('reports.')->group(function (): void {
    Route::middleware('permission:reports.employees')->prefix('employees')->name('employees.')->group(function (): void {
        Route::get('list', [EmployeeReportsController::class, 'list'])->name('list');
        Route::get('headcount', [EmployeeReportsController::class, 'headcount'])->name('headcount');
    });
    Route::middleware('permission:reports.payroll')->prefix('payroll')->name('payroll.')->group(function (): void {
        foreach (['runs', 'register', 'history', 'remittances', 'ytd'] as $report) {
            Route::get($report, [PayrollReportsController::class, $report])->name($report);
        }
    });
    Route::middleware('permission:audit.read')->prefix('access-reviews')->name('access-reviews.')->group(function (): void {
        Route::get('/', [AccessReviewsController::class, 'index'])->name('index');
        Route::post('/', [AccessReviewsController::class, 'store'])->name('store');
        Route::get('{review}', [AccessReviewsController::class, 'show'])->name('show');
        Route::patch('{review}', [AccessReviewsController::class, 'update'])->name('update');
        Route::post('{review}/sign-off', [AccessReviewsController::class, 'signOff'])->middleware('reauth')->name('sign-off');
    });
    // The export pipeline (spec 11 §4): any signed-in user, for their own exports. The report's own permission is
    // checked when the export is requested (RequestExport).
    Route::middleware('authenticated')->prefix('exports')->name('exports.')->group(function (): void {
        Route::get('/', [ExportsController::class, 'index'])->name('index');
        Route::post('/', [ExportsController::class, 'store'])->middleware(['reauth', 'throttle:exports'])->name('store');
        Route::get('{export}', [ExportsController::class, 'show'])->name('show');
        Route::get('{export}/download', [ExportsController::class, 'download'])->name('download');
        Route::get('{export}/rows', [ExportsController::class, 'rows'])->name('rows');
    });
    foreach (array_keys(SalesReports::REPORTS) as $report) {
        Route::get("sales/{$report}", SalesReportsController::class)->middleware('permission:reports.sales')
            ->defaults('report', $report)->name("sales.{$report}");
    }
});
