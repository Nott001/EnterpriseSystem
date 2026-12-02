<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Payroll\Database\Seeders\RuleSetSeeder;
use Modules\Payroll\Domain\RuleSets\StandardRuleSets;

it('seeds the four standard rule sets as active version 1, once', function (): void {
    app()->call([app(RuleSetSeeder::class), 'run']);
    app()->call([app(RuleSetSeeder::class), 'run']);

    $rows = DB::table('pay_rule_sets')->orderBy('code')->get(['code', 'version', 'status', 'effective_from', 'definition']);

    expect($rows->pluck('code')->all())->toBe(['LEGACY_2019', 'LEGACY_2019_TABLE', 'PH_2025', 'PH_2025_MONTHLY'])
        ->and($rows->pluck('version')->unique()->all())->toBe([1])
        ->and($rows->pluck('status')->unique()->all())->toBe(['active'])
        ->and($rows->pluck('effective_from', 'code')->all())->toBe([
            'LEGACY_2019' => '2019-01-01', 'LEGACY_2019_TABLE' => '2019-01-01', 'PH_2025' => '2025-01-01', 'PH_2025_MONTHLY' => '2025-01-01',
        ])
        ->and(json_decode((string) $rows[2]->definition, true))->toEqual(StandardRuleSets::definition('PH_2025'));
});

it('leaves an existing code alone', function (): void {
    app()->call([app(RuleSetSeeder::class), 'run']);
    DB::table('pay_rule_sets')->where('code', 'PH_2025')->update(['name' => 'Changed by an approver']);

    app()->call([app(RuleSetSeeder::class), 'run']);

    expect(DB::table('pay_rule_sets')->where('code', 'PH_2025')->value('name'))->toBe('Changed by an approver');
});
