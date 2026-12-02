<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Employees\Application\Employees\EmployeeRegistry;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

beforeEach(function (): void {
    $this->officer = $this->signInAs(['PAYROLL_OFFICER']);
});

it('creates a run with one entry per employee in the group, snapshots and defaults (ADR 034 item 14)', function (): void {
    $ana = $this->employee();
    $ben = $this->employee(['basic_rate_centavos' => 20_000, 'default_basic_hours_x100' => 8_000]);
    $this->employee(['payroll_group' => 'MONTHLY']);
    $this->employee(['date_hired' => '2026-11-20']); // hired after the period

    $run = $this->createRun('2026-11-A')->assertCreated()
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.headcount', 2)
        ->assertJsonPath('data.rule_set.code', 'PH_2025')->assertJsonPath('data.period.code', '2026-11-A')
        ->assertJsonPath('data.created_by.id', $this->officer->ulid)->json('data');

    $shown = $this->getJson("/api/v1/payroll/runs/{$run['id']}")->assertOk()->assertJsonPath('data.entries.meta.page.total', 2)->json('data.entries.data');
    expect(array_column(array_column($shown, 'employee'), 'id'))->toEqualCanonicalizing([$ana->ulid, $ben->ulid]);
    $entry = $this->entryOf($run['id'], $ben->ulid);
    expect($entry['inputs'])->toMatchArray(['basic_rate_centavos' => 20_000, 'basic_hours_x100' => 8_000, 'honorarium_hours_x100' => 0])
        ->and($entry['employee']['employee_no'])->toBe($ben->employee_no)
        ->and($entry['status'])->toBe('draft');

    $this->createRun('2026-11-A')->assertStatus(409)->assertJsonPath('code', 'PAYRUN_EXISTS_FOR_PERIOD');
    expect(DB::table('aud_logs')->where('action', 'pay_run.created')->count())->toBe(1);
});

it('includes someone who left during the period', function (): void {
    $left = $this->employee();
    app(EmployeeRegistry::class)->archive($left, '2026-11-10', 'Resigned');

    $this->createRun('2026-11-A')->assertCreated()->assertJsonPath('data.headcount', 1);
    $this->createRun('2026-11-B')->assertCreated()->assertJsonPath('data.headcount', 0);
});

it('picks the rule set by date and group, and needs a reason to override it (ADR 034 item 12)', function (): void {
    $this->employee(['payroll_group' => 'MONTHLY']);
    $legacy = (string) DB::table('pay_rule_sets')->where('code', 'LEGACY_2019')->value('ulid');
    $monthly = (string) DB::table('pay_rule_sets')->where('code', 'PH_2025_MONTHLY')->value('ulid');

    $this->createRun('2026-11', 'MONTHLY')->assertCreated()->assertJsonPath('data.rule_set.code', 'PH_2025_MONTHLY');
    $this->createRun('2026-10-A', 'SEMI_MONTHLY', ['rule_set_id' => $legacy])->assertStatus(422)
        ->assertJsonPath('errors.rule_set_override_reason.0', 'Give a reason for using a rule set other than PH_2025 v1.');
    $this->createRun('2026-10-A', 'SEMI_MONTHLY', ['rule_set_id' => $monthly, 'rule_set_override_reason' => 'Test'])->assertStatus(422)
        ->assertJsonPath('errors.rule_set_id.0', 'This rule set is for 12 pay periods a year; this group has 24.');
    $this->createRun('2026-10-A', 'SEMI_MONTHLY', ['rule_set_id' => $legacy, 'rule_set_override_reason' => 'Keep the legacy flat rates'])->assertCreated()
        ->assertJsonPath('data.rule_set.code', 'LEGACY_2019')->assertJsonPath('data.rule_set_override_reason', 'Keep the legacy flat rates');
    $this->createRun('2018-11-A')->assertStatus(422)->assertJsonPath('code', 'NO_RULESET_EFFECTIVE');
});

it('prefills active loans and savings that have started, and skips paused or later ones (ADR 034 item 9)', function (): void {
    $ana = $this->employee();
    $sss = $this->loan($ana->ulid, 'sss_loan', 50_000, 80_000);
    $savings = $this->loan($ana->ulid, 'savings_deposit', 0, 20_000);
    $this->loan($ana->ulid, 'salary_loan', 100_000, 10_000, status: 'paused');
    $this->loan($ana->ulid, 'pagibig_loan', 100_000, 10_000, '2026-12-A');
    $this->loan($ana->ulid, 'other_loan', 0, 10_000, status: 'closed');

    $run = $this->createRun('2026-11-A')->json('data');
    $lines = collect($this->entryOf($run['id'], $ana->ulid)['lines'])->whereIn('kind', ['loan', 'savings'])->values();

    expect($lines->map(fn ($l) => [$l['kind'], $l['loan_id'], $l['amount_centavos']])->all())->toBe([
        ['loan', $sss, 50_000], // min(amortization, balance)
        ['savings', $savings, 20_000],
    ]);
});

it('computes, keeps entered lines, and goes back to DRAFT on an edit (acceptance 4, ADR 034 item 4)', function (): void {
    $ana = $this->employee();
    $run = $this->createRun('2026-11-A')->json('data');
    $entry = $this->entryOf($run['id'], $ana->ulid);
    $entry = $this->patchEntry($run['id'], $entry, [
        'other_deductions' => [['code' => 'OTHER_1', 'amount_centavos' => 15_000, 'note' => 'Canteen']],
        'adjustments' => [['label' => 'Underpaid hours', 'amount_centavos' => 25_000]],
    ])->assertOk()->json('data');

    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk()->assertJsonPath('data.status', 'computed')
        ->assertJsonPath('data.totals.gross_centavos', 1_125_000);
    $computed = $this->entryOf($run['id'], $ana->ulid);
    $byCode = collect($computed['lines'])->keyBy('code');
    expect($computed['status'])->toBe('computed')
        ->and($computed['results']['gross_centavos'])->toBe(1_125_000)
        ->and($computed['results']['other_deductions_centavos'])->toBe(15_000)
        ->and($computed['results']['net_centavos'])->toBe(1_125_000 - $computed['results']['total_deductions_centavos'])
        ->and($byCode['BASIC'])->toMatchArray(['kind' => 'earning', 'quantity_x100' => 8_800, 'rate_centavos' => 12_500, 'amount_centavos' => 1_100_000])
        ->and($byCode['OTHER_1'])->toMatchArray(['label' => 'Other 1', 'note' => 'Canteen', 'entered' => true])
        ->and($byCode['ADJUSTMENT']['amount_centavos'])->toBe(25_000)
        ->and($byCode->keys()->all())->toBe(['BASIC', 'ADJUSTMENT', 'SSS', 'PHILHEALTH', 'PAGIBIG', 'WITHHOLDING_TAX', 'OTHER_1']);

    // Compute again: the same lines, not duplicated.
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk();
    expect(collect($this->entryOf($run['id'], $ana->ulid)['lines'])->pluck('code')->all())->toBe($byCode->keys()->all());

    $this->patchEntry($run['id'], $this->entryOf($run['id'], $ana->ulid), ['basic_hours_x100' => 9_000])->assertOk()
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.inputs.basic_hours_x100', 9_000);
    $this->getJson("/api/v1/payroll/runs/{$run['id']}")->assertJsonPath('data.status', 'draft');
    expect(json_decode((string) DB::table('pay_entries')->where('ulid', $entry['id'])->value('edited_by'), true))->toBe([$this->officer->ulid])
        ->and(DB::table('aud_logs')->where('action', 'pay_run.reopened')->count())->toBe(1);
});

it('needs If-Match and a reason for rate changes; the reason becomes the earning line note', function (): void {
    $ana = $this->employee();
    $run = $this->createRun('2026-11-A')->json('data');
    $entry = $this->entryOf($run['id'], $ana->ulid);

    $this->patchJson("/api/v1/payroll/runs/{$run['id']}/entries/{$entry['id']}", ['basic_hours_x100' => 1])->assertStatus(428);
    $this->patchEntry($run['id'], ['etag' => '"stale"'] + $entry, ['basic_hours_x100' => 1])->assertStatus(412);
    $this->patchEntry($run['id'], $entry, ['basic_rate_centavos' => 13_000])->assertStatus(422)
        ->assertJsonPath('errors.rate_change_reason.0', 'Give a reason for changing a rate.');
    $this->patchEntry($run['id'], $entry, ['basic_rate_centavos' => 13_000, 'rate_change_reason' => 'Promotion'])->assertOk();
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk();

    $basic = collect($this->entryOf($run['id'], $ana->ulid)['lines'])->firstWhere('code', 'BASIC');
    expect($basic)->toMatchArray(['rate_centavos' => 13_000, 'amount_centavos' => 1_144_000, 'note' => 'Promotion'])
        ->and(DB::table('aud_logs')->where('action', 'pay_entry.updated')->latest('id')->value('reason'))->toBe('Promotion');
});

it('checks loan deductions against the balance and needs a reason for a change', function (): void {
    $ana = $this->employee();
    $loan = $this->loan($ana->ulid, 'sss_loan', 50_000, 20_000);
    $run = $this->createRun('2026-11-A')->json('data');
    $entry = $this->entryOf($run['id'], $ana->ulid);

    $this->patchEntry($run['id'], $entry, ['loans' => [['loan_id' => $loan, 'amount_centavos' => 60_000, 'reason' => 'Pay off']]])
        ->assertStatus(422)->assertJsonPath('code', 'LOAN_AMOUNT_EXCEEDS_BALANCE')->assertJsonStructure(['errors' => ['loans.0.amount_centavos']]);
    $this->patchEntry($run['id'], $entry, ['loans' => [['loan_id' => $loan, 'amount_centavos' => 50_000]]])
        ->assertStatus(422)->assertJsonPath('detail', 'Give a reason for changing this deduction.')->assertJsonStructure(['errors' => ['loans.0.reason']]);
    $this->patchEntry($run['id'], $entry, ['loans' => [['loan_id' => '01KB0PN0000000000000000999', 'amount_centavos' => 1]]])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['loans.0.loan_id']]);
    $this->patchEntry($run['id'], $entry, ['loans' => [['loan_id' => $loan, 'amount_centavos' => 50_000, 'reason' => 'Pays it off']]])->assertOk();

    expect(collect($this->entryOf($run['id'], $ana->ulid)['lines'])->firstWhere('kind', 'loan'))
        ->toMatchArray(['amount_centavos' => 50_000, 'note' => 'Pays it off']);
});

it('refuses to let anyone edit their own pay entry (ADR 034 item 5)', function (): void {
    $ana = $this->employee();
    DB::table('iam_users')->where('id', $this->officer->id)->update(['employee_ulid' => $ana->ulid, 'version' => DB::raw('version + 1')]);
    $this->switchTo($this->officer->fresh());
    $run = $this->createRun('2026-11-A')->json('data');
    $entry = $this->entryOf($run['id'], $ana->ulid);

    $this->patchEntry($run['id'], $entry, ['basic_hours_x100' => 10_000])->assertForbidden()->assertJsonPath('code', 'PAYRUN_SOD_VIOLATION');
});

it('marks NET_NEGATIVE entries as errors', function (): void {
    $ana = $this->employee();
    $run = $this->createRun('2026-11-A')->json('data');
    $entry = $this->entryOf($run['id'], $ana->ulid);
    $this->patchEntry($run['id'], $entry, ['other_deductions' => [['code' => 'OTHER_2', 'amount_centavos' => 5_000_000]]])->assertOk();

    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk()->assertJsonPath('data.status', 'computed');
    $computed = $this->entryOf($run['id'], $ana->ulid);
    expect($computed['status'])->toBe('error')->and($computed['warnings'])->toContain('NET_NEGATIVE')
        ->and($computed['results']['net_centavos'])->toBeLessThan(0);
});

it("refuses cut-off 2 while the month's cut-off 1 run is unreleased, and falls back without one (ADR 034 item 6)", function (): void {
    $this->employee();
    $b = $this->createRun('2026-11-B')->json('data');
    $this->postJson("/api/v1/payroll/runs/{$b['id']}/compute")->assertOk()->assertJsonPath('data.status', 'computed');

    $this->createRun('2026-11-A')->assertCreated();
    $this->postJson("/api/v1/payroll/runs/{$b['id']}/compute")->assertStatus(409)->assertJsonPath('code', 'PRIOR_CUTOFF_NOT_RELEASED');
});

it('computes chosen entries only and rejects entries from elsewhere', function (): void {
    $ana = $this->employee();
    $this->employee();
    $run = $this->createRun('2026-11-A')->json('data');
    $entry = $this->entryOf($run['id'], $ana->ulid);

    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute", ['entry_ids' => [$entry['id']]])->assertOk()->assertJsonPath('data.status', 'draft');
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute", ['entry_ids' => ['01KB0PN0000000000000000999']])->assertStatus(422)
        ->assertJsonPath('errors.entry_ids.0', 'Choose entries from this run.');
    expect(DB::table('pay_entries')->where('status', 'computed')->count())->toBe(1);
});

it('syncs new employees into a draft or computed run, back to DRAFT (ADR 034 item 15)', function (): void {
    $this->employee();
    $run = $this->createRun('2026-11-A')->json('data');
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk();

    $this->postJson("/api/v1/payroll/runs/{$run['id']}/sync-entries")->assertOk()->assertJsonPath('meta.added', 0)->assertJsonPath('data.status', 'computed');
    $this->employee();
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/sync-entries")->assertOk()->assertJsonPath('meta.added', 1)
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.headcount', 2);
});

it('lists runs newest first, filtered, for officers and approvers only', function (): void {
    $this->createRun('2026-10-A')->assertCreated();
    $this->createRun('2026-11-A')->assertCreated();

    $this->getJson('/api/v1/payroll/runs')->assertOk()->assertJsonPath('meta.page.total', 2)->assertJsonPath('data.0.period.code', '2026-11-A');
    $this->getJson('/api/v1/payroll/runs?filter[status]=released')->assertOk()->assertJsonPath('meta.page.total', 0);
    $this->getJson('/api/v1/payroll/runs?filter[status]=bogus')->assertStatus(400);

    $this->switchTo($this->makeUser(['PAYROLL_APPROVER']));
    $this->getJson('/api/v1/payroll/runs')->assertOk();
    $this->createRun('2026-09-A')->assertForbidden();
    $this->switchTo($this->makeUser(['AUDITOR']));
    $this->getJson('/api/v1/payroll/runs')->assertForbidden();
});
