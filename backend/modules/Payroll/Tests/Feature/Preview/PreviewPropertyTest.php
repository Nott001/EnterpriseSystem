<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Payroll\Domain\Engine\LineKind;
use Modules\Payroll\Domain\Runs\LineOrder;
use Modules\Payroll\Tests\Feature\Support\PayrollApi;
use Tests\Support\SignsIn;

uses(SignsIn::class, PayrollApi::class);

/*
| Acceptance 8 (ADR 034 item 11): the preview endpoint matches the stored compute result for the same inputs.
| Five fixed seeds × 100 random entries = 500 inputs, across three rule sets. A failure names its seed and entry.
*/
const PREVIEW_SEEDS = [
    [1001, '2026-01-A', 'PH_2025'],
    [1002, '2026-02-A', 'LEGACY_2019'],
    [1003, '2026-03-A', 'LEGACY_2019_TABLE'],
    [1004, '2026-04-A', 'PH_2025'],
    [1005, '2026-05-A', 'LEGACY_2019'],
];

/** @return array<string, mixed> Random engine inputs from the seeded generator. */
function randomPayInputs(): array
{
    $maybe = fn (int $percent) => mt_rand(1, 100) <= $percent;
    $lines = function (int $max, callable $make): array {
        $out = [];
        for ($i = 0, $n = mt_rand(0, $max); $i < $n; $i++) {
            $out[] = $make($i);
        }

        return $out;
    };

    return [
        'basic_rate_centavos' => mt_rand(0, 200_000), 'basic_hours_x100' => mt_rand(0, 20_000),
        'honorarium_rate_centavos' => $maybe(40) ? mt_rand(1, 100_000) : 0, 'honorarium_hours_x100' => $maybe(40) ? mt_rand(1, 5_000) : 0,
        'other_rate_centavos' => $maybe(30) ? mt_rand(1, 80_000) : 0, 'other_hours_x100' => $maybe(30) ? mt_rand(1, 4_000) : 0,
        'loans' => $lines(2, fn (int $i) => ['code' => 'SSS_LOAN', 'label' => 'SSS loan', 'amount_centavos' => mt_rand(0, 300_000)]),
        'savings' => $lines(1, fn (int $i) => ['code' => 'SAVINGS_DEPOSIT', 'label' => 'Savings deposit', 'amount_centavos' => mt_rand(0, 100_000)]),
        'other_deductions' => $lines(2, fn (int $i) => ['code' => 'OTHER_'.($i + 1), 'amount_centavos' => mt_rand(0, 500_000)]),
        'adjustments' => $lines(2, fn (int $i) => ['label' => 'Adjustment '.($i + 1), 'amount_centavos' => mt_rand(-100_000, 300_000) ?: 1]),
    ];
}

it('matches the stored compute result for 500 seeded random inputs (acceptance 8)', function (): void {
    $this->signInAs(['PAYROLL_OFFICER']);
    // 500 previews from one session in well under a minute; the limiter itself is covered by RateLimitTest.
    config(['rate-limits.api.per_minute' => 1000]);
    $checked = 0;

    foreach (PREVIEW_SEEDS as [$seed, $periodCode, $ruleSetCode]) {
        mt_srand($seed);
        $ruleSet = DB::table('pay_rule_sets')->where('code', $ruleSetCode)->first(['id', 'ulid']);
        $run = $this->createRun($periodCode, extra: $ruleSetCode === 'PH_2025' ? [] : ['rule_set_id' => $ruleSet->ulid, 'rule_set_override_reason' => 'Property test'])
            ->assertCreated()->json('data');
        $runId = (int) DB::table('pay_runs')->where('ulid', $run['id'])->value('id');

        $inputs = [];
        for ($n = 0; $n < 100; $n++) {
            $in = randomPayInputs();
            $entryUlid = sprintf('01KB0PRP%04d%014d', $seed % 10000, $n);
            $inputs[$entryUlid] = $in;
            $entryId = DB::table('pay_entries')->insertGetId(array_merge([
                'ulid' => $entryUlid, 'run_id' => $runId, 'employee_ulid' => sprintf('01KB0PRE%04d%014d', $seed % 10000, $n),
                'employee_no' => sprintf('P%05d', $n), 'employee_name' => "Property {$n}", 'department_name' => '', 'position_title' => '',
                'status' => 'draft', 'warnings' => null, 'edited_by' => '[]', 'version' => 1,
                'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
                'gross_centavos' => 0, 'sss_centavos' => 0, 'philhealth_centavos' => 0, 'pagibig_centavos' => 0, 'taxable_centavos' => 0,
                'tax_centavos' => 0, 'loans_centavos' => 0, 'other_deductions_centavos' => 0, 'total_deductions_centavos' => 0, 'net_centavos' => 0,
            ], array_intersect_key($in, array_flip([
                'basic_rate_centavos', 'basic_hours_x100', 'honorarium_rate_centavos', 'honorarium_hours_x100', 'other_rate_centavos', 'other_hours_x100',
            ]))));
            $rows = [];
            foreach (['loans' => 'loan', 'savings' => 'savings', 'other_deductions' => 'other', 'adjustments' => 'adjustment'] as $key => $kind) {
                foreach ($in[$key] as $i => $line) {
                    $rows[] = [
                        'entry_id' => $entryId, 'kind' => $kind, 'code' => $line['code'] ?? 'ADJUSTMENT', 'label' => $line['label'] ?? 'Other '.($i + 1),
                        'amount_centavos' => $line['amount_centavos'], 'sort' => LineOrder::sort(LineKind::from($kind), $i),
                    ];
                }
            }
            if ($rows !== []) {
                DB::table('pay_entry_lines')->insert($rows);
            }
        }

        $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk();

        foreach ($inputs as $entryUlid => $in) {
            $stored = DB::table('pay_entries')->where('ulid', $entryUlid)->first();
            $storedLines = DB::table('pay_entry_lines')->where('entry_id', $stored->id)->orderBy('sort')->get(['kind', 'code', 'amount_centavos'])
                ->map(fn ($l) => $l->kind.':'.$l->code.':'.$l->amount_centavos)->all();
            $preview = $this->postJson('/api/v1/payroll/preview', ['rule_set_id' => $ruleSet->ulid, 'inputs' => $in])->assertOk()->json('data');
            $t = $preview['totals'];
            $previewLines = collect($preview['lines'])->sortBy(fn ($l) => LineOrder::sort(LineKind::from($l['kind']), 0))
                ->map(fn ($l) => $l['kind'].':'.$l['code'].':'.$l['amount_centavos'])->values()->all();
            $warnings = array_values(array_filter([$t['error'], ...$preview['warnings']]));

            $context = "seed {$seed}, entry {$entryUlid}";
            expect([
                (int) $stored->gross_centavos, (int) $stored->sss_centavos, (int) $stored->philhealth_centavos, (int) $stored->pagibig_centavos,
                (int) $stored->taxable_centavos, (int) $stored->tax_centavos, (int) $stored->loans_centavos, (int) $stored->other_deductions_centavos,
                (int) $stored->total_deductions_centavos, (int) $stored->net_centavos,
            ])->toBe([
                max(0, $t['gross_centavos']), $t['sss_centavos'], $t['philhealth_centavos'], $t['pagibig_centavos'], $t['taxable_centavos'],
                $t['tax_centavos'], $t['loans_centavos'] + $t['savings_centavos'], $t['other_deductions_centavos'],
                $t['total_deductions_centavos'], $t['net_centavos'],
            ], $context)
                ->and(json_decode((string) ($stored->warnings ?? '[]'), true) ?? [])->toBe($warnings, $context)
                ->and($storedLines)->toEqualCanonicalizing($previewLines, $context);
            $checked++;
        }
    }

    expect($checked)->toBe(500);
});

it('previews with an entry: the run rule set and its cut-off 2 context', function (): void {
    $this->signInAs(['PAYROLL_OFFICER']);
    $ana = $this->employee();
    $run = $this->createRun('2026-11-A')->json('data');
    $entry = $this->entryOf($run['id'], $ana->ulid);
    $this->postJson("/api/v1/payroll/runs/{$run['id']}/compute")->assertOk();
    $stored = $this->entryOf($run['id'], $ana->ulid)['results'];

    $this->postJson('/api/v1/payroll/preview', ['entry_id' => $entry['id'], 'inputs' => $entry['inputs']])->assertOk()
        ->assertJsonPath('data.totals.net_centavos', $stored['net_centavos'])->assertJsonPath('data.totals.basic_centavos', 1_100_000);
});

it('validates preview requests and needs payroll.prepare or payroll.rules.manage', function (): void {
    $this->signInAs(['PAYROLL_APPROVER']);
    $ruleSet = (string) DB::table('pay_rule_sets')->where('code', 'PH_2025')->value('ulid');
    $this->postJson('/api/v1/payroll/preview', ['rule_set_id' => $ruleSet, 'inputs' => ['basic_rate_centavos' => 10_000, 'basic_hours_x100' => 8_000]])
        ->assertOk()->assertJsonPath('data.totals.gross_centavos', 800_000);
    $this->postJson('/api/v1/payroll/preview', ['inputs' => ['basic_hours_x100' => -1, 'bogus' => 1]])->assertStatus(422)
        ->assertJsonValidationErrors(['rule_set_id', 'inputs.basic_hours_x100', 'inputs.bogus']);
    $this->postJson('/api/v1/payroll/preview', ['rule_set_id' => $ruleSet, 'cutoff_index' => 2, 'inputs' => ['basic_rate_centavos' => 10_000, 'basic_hours_x100' => 8_000],
        'prior_cutoff' => ['gross_centavos' => 800_000, 'basic_centavos' => 800_000, 'sss_centavos' => 40_000, 'philhealth_centavos' => 20_000, 'pagibig_centavos' => 10_000]])
        ->assertOk();

    $this->switchTo($this->makeUser(['AUDITOR']));
    $this->postJson('/api/v1/payroll/preview', ['rule_set_id' => $ruleSet, 'inputs' => []])->assertForbidden();
});
