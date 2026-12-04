<?php

declare(strict_types=1);

namespace Modules\Payroll\Contracts;

/**
 * What Reporting (spec 11) may read about payroll (spec 10 §8). Callers enforce their own permissions: this contract
 * does not check who is asking. Totals count released runs only; dates are YYYY-MM-DD pay dates, inclusive.
 */
interface PayrollReader
{
    public function run(string $runUlid): ?PayRunSummary;

    /** @return list<PayRunSummary> Released runs with a pay date in the range, oldest first. */
    public function releasedRuns(string $fromPayDate, string $toPayDate): array;

    /** @return list<PayRunSummary> Runs in this status (draft, computed, submitted, approved, released), oldest pay date first. */
    public function runsInStatus(string $status): array;

    /**
     * @return list<PayRunSummary> Submitted runs this user may approve or reject: not ones they created, submitted or
     *                             edited an entry in (segregation of duties, ADR 034 item 5). Oldest pay date first.
     */
    public function runsAwaitingDecisionBy(string $userUlid): array;

    /** The run of the group's period that contains $date (YYYY-MM-DD), in any status, or null when there is none. */
    public function runForDate(string $payrollGroup, string $date): ?PayRunSummary;

    /** @return list<PayEntrySummary> By employee number. */
    public function entries(string $runUlid): array;

    /** @return list<PayLineView> In payslip order. */
    public function lines(string $entryUlid): array;

    /** @return list<PayslipSummary> Released payslips, newest first. */
    public function payslipsOf(string $employeeUlid): array;

    /** One employee's released totals from 1 January of the pay date's year up to and including it. */
    public function yearToDate(string $employeeUlid, string $upToPayDate): PayTotals;

    /** Released totals for every employee with a pay date in the range (SSS, PhilHealth, Pag-IBIG and BIR remittances). */
    public function remittance(string $fromPayDate, string $toPayDate): PayTotals;
}
