<?php

declare(strict_types=1);

namespace Modules\Reporting\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\DemoActor;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Reporting\Application\AccessReviews\AccessReviews;
use RuntimeException;

/**
 * An access review in progress for the staging demo (ADR 039): the demo IT admin starts it and keeps or changes each
 * demo account, leaving every other account for a real reviewer. Runs once: it stops if any review exists.
 */
final class ReportingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(DemoActor::ENVIRONMENTS)) {
            throw new RuntimeException('Demo data runs only in local, staging and testing.');
        }
        if (DB::table('rpt_access_reviews')->exists()) {
            return;
        }
        $reviewer = app(UserDirectory::class)->ulidForUsername('demo.itadmin') ?? throw new RuntimeException('Run IdentityDemoSeeder first (demo.itadmin).');
        $reviews = app(AccessReviews::class);
        $ulid = $reviews->start($reviewer);

        $decisions = [];
        foreach ($reviews->show($ulid)['items'] ?? [] as $item) {
            $username = (string) ($item['snapshot']['username'] ?? '');
            if ($item['user_id'] === $reviewer || ! str_starts_with($username, 'demo.')) {
                continue;
            }
            $decisions[] = $username === 'demo.auditor'
                ? ['user_id' => $item['user_id'], 'decision' => 'change', 'comment' => 'Administrator access for the year-end audit ends with it.']
                : ['user_id' => $item['user_id'], 'decision' => 'keep', 'comment' => null];
        }
        if ($decisions !== []) {
            $reviews->decide($ulid, $reviews->versionOf($ulid), array_slice($decisions, 0, 100), $reviewer);
        }
    }
}
