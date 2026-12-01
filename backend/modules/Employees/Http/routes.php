<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Employees\Http\Employees\EmployeePhotoController;
use Modules\Employees\Http\Employees\EmployeesController;
use Modules\Employees\Http\Organisation\OrganisationController;

/*
| Employees routes (spec 07 §5), mounted under /api/v1. Field sets per permission are decided by the presenter;
| request parameters never widen them (AC-04). "a|b" in a permission guard means either.
*/
Route::name('employees.')->prefix('employees')->group(function (): void {
    Route::get('/', [EmployeesController::class, 'index'])->middleware('permission:employees.read|employees.read_directory')->name('index');
    Route::get('export', [EmployeesController::class, 'export'])->middleware(['permission:reports.employees', 'reauth', 'throttle:exports'])->name('export');
    Route::post('/', [EmployeesController::class, 'store'])->middleware(['permission:employees.manage', 'idempotent'])->name('store');

    Route::prefix('{employee}')->where(['employee' => '[0-9A-HJKMNP-TV-Z]{26}'])->group(function (): void {
        Route::get('/', [EmployeesController::class, 'show'])->middleware('permission:employees.read')->name('show');
        Route::patch('/', [EmployeesController::class, 'update'])->middleware('permission:employees.manage')->name('update');
        Route::post('reveal', [EmployeesController::class, 'reveal'])->middleware(['permission:employees.read_sensitive|employees.read_pay_ids', 'reauth'])->name('reveal');
        Route::post('archive', [EmployeesController::class, 'archive'])->middleware(['permission:employees.manage', 'reauth'])->name('archive');
        Route::get('timeline', [EmployeesController::class, 'timeline'])->middleware('permission:employees.read')->name('timeline');
        Route::get('photo', [EmployeePhotoController::class, 'show'])->middleware('permission:employees.read')->name('photo.show');
        Route::post('photo', [EmployeePhotoController::class, 'store'])->middleware(['permission:employees.manage', 'throttle:uploads'])->name('photo.store');
        Route::delete('photo', [EmployeePhotoController::class, 'destroy'])->middleware('permission:employees.manage')->name('photo.destroy');
        Route::post('reinstate', [EmployeesController::class, 'reinstate'])->middleware(['permission:employees.manage', 'reauth'])->name('reinstate');
    });
});

Route::name('employees.')->group(function (): void {
    $ulid = '[0-9A-HJKMNP-TV-Z]{26}';
    Route::get('departments', [OrganisationController::class, 'departments'])->middleware('permission:employees.read|employees.read_directory')->name('departments.index');
    Route::post('departments', [OrganisationController::class, 'storeDepartment'])->middleware('permission:employees.manage')->name('departments.store');
    Route::patch('departments/{department}', [OrganisationController::class, 'updateDepartment'])->middleware('permission:employees.manage')->where('department', $ulid)->name('departments.update');
    Route::get('positions', [OrganisationController::class, 'positions'])->middleware('permission:employees.read|employees.read_directory')->name('positions.index');
    Route::post('positions', [OrganisationController::class, 'storePosition'])->middleware('permission:employees.manage')->name('positions.store');
    Route::patch('positions/{position}', [OrganisationController::class, 'updatePosition'])->middleware('permission:employees.manage')->where('position', $ulid)->name('positions.update');
});
