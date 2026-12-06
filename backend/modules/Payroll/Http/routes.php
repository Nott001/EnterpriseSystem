<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Payroll\Http\LoansController;
use Modules\Payroll\Http\PayslipsController;
use Modules\Payroll\Http\PeriodsController;
use Modules\Payroll\Http\PreviewController;
use Modules\Payroll\Http\RuleSetsController;
use Modules\Payroll\Http\RunsController;

/*
| Payroll routes (spec 10 §6, ADR 034), mounted under /api/v1. "a|b" in a permission guard means either.
| Rule sets are read by their managers and by anyone with payroll reports (the Auditor, ADR 034 build notes).
*/
$ulid = '[0-9A-HJKMNP-TV-Z]{26}';
$rules = 'permission:payroll.rules.manage';
$rulesRead = 'permission:payroll.rules.manage|reports.payroll|payroll.prepare|payroll.approve';
$prepare = 'permission:payroll.prepare';
$runsRead = 'permission:payroll.prepare|payroll.approve';
$approve = 'permission:payroll.approve';

Route::name('payroll.')->prefix('payroll')->group(function () use ($ulid, $rules, $rulesRead, $prepare, $runsRead, $approve): void {
    Route::post('preview', PreviewController::class)->middleware('permission:payroll.prepare|payroll.rules.manage')->name('preview');
    Route::get('periods', [PeriodsController::class, 'index'])->middleware($prepare)->name('periods.index');
    Route::post('periods', [PeriodsController::class, 'store'])->middleware($prepare)->name('periods.store');

    Route::get('payslips/{payslip}', [PayslipsController::class, 'show'])->where('payslip', $ulid)
        ->middleware('permission:payroll.prepare|payroll.approve|reports.payroll|self.payslips')->name('payslips.show');
    Route::get('loans', [LoansController::class, 'index'])->middleware($prepare)->name('loans.index');
    Route::post('loans', [LoansController::class, 'store'])->middleware([$prepare, 'idempotent'])->name('loans.store');
    Route::get('loans/{loan}', [LoansController::class, 'show'])->where('loan', $ulid)->middleware($prepare)->name('loans.show');
    Route::patch('loans/{loan}', [LoansController::class, 'update'])->where('loan', $ulid)->middleware($prepare)->name('loans.update');

    Route::get('runs', [RunsController::class, 'index'])->middleware($runsRead)->name('runs.index');
    Route::post('runs', [RunsController::class, 'store'])->middleware($prepare)->name('runs.store');
    Route::prefix('runs/{run}')->where(['run' => $ulid])->name('runs.')->group(function () use ($ulid, $prepare, $runsRead, $approve): void {
        Route::get('/', [RunsController::class, 'show'])->middleware($runsRead)->name('show');
        Route::post('sync-entries', [RunsController::class, 'sync'])->middleware($prepare)->name('sync');
        Route::post('compute', [RunsController::class, 'compute'])->middleware($prepare)->name('compute');
        Route::post('submit', [RunsController::class, 'submit'])->middleware($prepare)->name('submit');
        Route::post('approve', [RunsController::class, 'approve'])->middleware([$approve, 'reauth', 'idempotent'])->name('approve');
        Route::post('reject', [RunsController::class, 'reject'])->middleware([$approve, 'reauth'])->name('reject');
        Route::post('release', [RunsController::class, 'release'])->middleware([$approve, 'reauth', 'idempotent'])->name('release');
        Route::get('entries/{entry}', [RunsController::class, 'showEntry'])->where('entry', $ulid)->middleware($runsRead)->name('entries.show');
        Route::patch('entries/{entry}', [RunsController::class, 'updateEntry'])->where('entry', $ulid)->middleware($prepare)->name('entries.update');
    });

    Route::get('rule-sets', [RuleSetsController::class, 'index'])->middleware($rulesRead)->name('rule_sets.index');
    Route::post('rule-sets', [RuleSetsController::class, 'store'])->middleware($rules)->name('rule_sets.store');
    Route::prefix('rule-sets/{ruleSet}')->where(['ruleSet' => $ulid])->name('rule_sets.')->group(function () use ($rules, $rulesRead): void {
        Route::get('/', [RuleSetsController::class, 'show'])->middleware($rulesRead)->name('show');
        Route::patch('/', [RuleSetsController::class, 'update'])->middleware($rules)->name('update');
        Route::post('activate', [RuleSetsController::class, 'activate'])->middleware([$rules, 'reauth'])->name('activate');
    });
});

Route::get('me/payslips', [PayslipsController::class, 'mine'])->middleware('permission:self.payslips')->name('me.payslips');
