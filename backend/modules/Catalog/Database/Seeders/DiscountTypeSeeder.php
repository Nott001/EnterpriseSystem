<?php

declare(strict_types=1);

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Reference discount types (spec 08 §2), run on every deploy. A code that already exists is left alone, so a rate
 * or name an admin changed is never reset by a deploy; only missing codes are added.
 */
final class DiscountTypeSeeder extends Seeder
{
    /** code => [name, kind, rate_ppm, requires_reference, active] */
    public const TYPES = [
        'SENIOR' => ['Senior citizen', 'percent_line', 300000, false, true],
        'EMPLOYEE' => ['Employee', 'percent_line', 150000, false, true],
        'REGULAR' => ['Regular customer', 'percent_line', 100000, false, true],
        'NONE' => ['No discount', 'percent_line', 0, false, true],
        // 20 % on the VAT-exclusive price plus VAT exemption; only on vat_inclusive profiles. Seeded disabled.
        'SENIOR_PWD_STATUTORY' => ['Senior citizen / PWD (statutory)', 'statutory_senior_pwd', 200000, true, false],
    ];

    public function run(UlidGenerator $ulids, Clock $clock): void
    {
        $now = $clock->now()->format('Y-m-d H:i:s.u');
        foreach (self::TYPES as $code => [$name, $kind, $rate, $reference, $active]) {
            if (DB::table('cat_discount_types')->where('code', $code)->exists()) {
                continue;
            }
            DB::table('cat_discount_types')->insert([
                'ulid' => $ulids->generate()->value, 'code' => $code, 'name' => $name, 'kind' => $kind, 'rate_ppm' => $rate,
                'requires_reference' => $reference, 'active' => $active, 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}
