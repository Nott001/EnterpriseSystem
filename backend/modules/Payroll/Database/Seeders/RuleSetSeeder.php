<?php

declare(strict_types=1);

namespace Modules\Payroll\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Payroll\Domain\RuleSets\RuleSetValidator;
use Modules\Payroll\Domain\RuleSets\StandardRuleSets;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Reference rule sets (spec 10 §2.5, 01b §9.6, ADR 034 item 12), run on every deploy. Each is seeded active as
 * version 1. A code that already exists is left alone, so later versions and activations are never undone.
 */
final class RuleSetSeeder extends Seeder
{
    /** The actor recorded for seeded rows: no user created them. */
    public const SYSTEM_ACTOR = '00000000000000000000000000';

    public function run(UlidGenerator $ulids, Clock $clock): void
    {
        $now = $clock->now()->format('Y-m-d H:i:s.u');
        foreach (StandardRuleSets::all() as $code => $set) {
            if (DB::table('pay_rule_sets')->where('code', $code)->exists()) {
                continue;
            }
            RuleSetValidator::parse($set['definition']); // never seed an invalid definition
            DB::table('pay_rule_sets')->insert([
                'ulid' => $ulids->generate()->value, 'code' => $code, 'version' => 1, 'name' => $set['name'],
                'definition' => json_encode($set['definition'], JSON_THROW_ON_ERROR), 'status' => 'active',
                'effective_from' => $set['effective_from'], 'created_by' => self::SYSTEM_ACTOR,
                'activated_by' => self::SYSTEM_ACTOR, 'activated_at' => $now, 'row_version' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}
