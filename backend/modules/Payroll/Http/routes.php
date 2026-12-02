<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Payroll\Http\PeriodsController;
use Modules\Payroll\Http\RuleSetsController;

/*
| Payroll routes (spec 10 §6, ADR 034), mounted under /api/v1. "a|b" in a permission guard means either.
| Rule sets are read by their managers and by anyone with payroll reports (the Auditor, ADR 034 build notes).
*/
$ulid = '[0-9A-HJKMNP-TV-Z]{26}';
$rules = 'permission:payroll.rules.manage';
$rulesRead = 'permission:payroll.rules.manage|reports.payroll|payroll.prepare|payroll.approve';
$prepare = 'permission:payroll.prepare';

Route::name('payroll.')->prefix('payroll')->group(function () use ($ulid, $rules, $rulesRead, $prepare): void {
    Route::get('periods', [PeriodsController::class, 'index'])->middleware($prepare)->name('periods.index');
    Route::post('periods', [PeriodsController::class, 'store'])->middleware($prepare)->name('periods.store');

    Route::get('rule-sets', [RuleSetsController::class, 'index'])->middleware($rulesRead)->name('rule_sets.index');
    Route::post('rule-sets', [RuleSetsController::class, 'store'])->middleware($rules)->name('rule_sets.store');
    Route::prefix('rule-sets/{ruleSet}')->where(['ruleSet' => $ulid])->name('rule_sets.')->group(function () use ($rules, $rulesRead): void {
        Route::get('/', [RuleSetsController::class, 'show'])->middleware($rulesRead)->name('show');
        Route::patch('/', [RuleSetsController::class, 'update'])->middleware($rules)->name('update');
        Route::post('activate', [RuleSetsController::class, 'activate'])->middleware([$rules, 'reauth'])->name('activate');
    });
});
