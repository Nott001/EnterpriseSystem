<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Settings\Application\PublishPrivacyNotice;
use Modules\Settings\Database\Seeders\PrivacyNoticeSeeder;
use Tests\Support\SignsIn;

uses(SignsIn::class);

// ADR 040 item 7: the standard OmniProduct privacy notice, published once a Super Admin exists.

it('waits for a Super Admin, then publishes version 1 once', function (): void {
    app(PrivacyNoticeSeeder::class)->run();
    expect(DB::table('sys_privacy_notices')->count())->toBe(0);

    $super = $this->makeUser(['SUPER_ADMIN']);
    app(PrivacyNoticeSeeder::class)->run();
    app(PrivacyNoticeSeeder::class)->run();

    $notice = DB::table('sys_privacy_notices')->first();
    expect(DB::table('sys_privacy_notices')->count())->toBe(1)
        ->and($notice->version)->toBe(1)
        ->and($notice->published_by)->toBe($super->ulid)
        ->and($notice->body_md)->toContain('Data Privacy Act of 2012')
        ->and(mb_strlen($notice->body_md))->toBeLessThan(PublishPrivacyNotice::MAX_LENGTH);
});
