<?php

declare(strict_types=1);

namespace Modules\Settings\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Domain\Clock;

/**
 * Publishes the standard OmniProduct privacy notice (modules/Settings/Resources/privacy-notice.md, ADR 040 item 7)
 * as version 1, only when no notice exists yet and a Super Admin can be named as its publisher. Later versions are
 * published from Settings, never by a seeder. Idempotent.
 */
final class PrivacyNoticeSeeder extends Seeder
{
    public const PATH = __DIR__.'/../../Resources/privacy-notice.md';

    public function run(): void
    {
        if (DB::table('sys_privacy_notices')->exists()) {
            return;
        }
        $publisher = DB::table('iam_users as u')
            ->join('iam_user_roles as ur', 'ur.user_id', '=', 'u.id')
            ->join('iam_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('r.code', 'SUPER_ADMIN')->orderBy('u.id')->value('u.ulid');
        if (! is_string($publisher)) {
            return;
        }
        DB::table('sys_privacy_notices')->insert([
            'version' => 1,
            'body_md' => (string) file_get_contents(self::PATH),
            'published_at' => app(Clock::class)->now()->format('Y-m-d H:i:s.u'),
            'published_by' => $publisher,
        ]);
    }
}
