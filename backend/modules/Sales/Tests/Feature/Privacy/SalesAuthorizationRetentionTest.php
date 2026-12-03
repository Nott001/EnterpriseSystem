<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Sales\Privacy\SalesAuthorizationRetentionHandler;
use Modules\Shared\Application\Privacy\HeldSubjects;

it('deletes authorizations one day after expiry and keeps newer ones', function (): void {
    $now = new DateTimeImmutable('2026-12-01T00:00:00Z');
    foreach ([['old', $now->modify('-2 days')], ['new', $now->modify('-1 hour')]] as [$ulid, $expires]) {
        DB::table('pos_authorizations')->insert([
            'ulid' => str_pad($ulid, 26, '0'), 'supervisor_user_ulid' => '01JD5Z8Q3N4M6P7R8S9T0V1W2X',
            'action' => 'void', 'terminal_ulid' => '01JD5Z8Q3N4M6P7R8S9T0V1W2Y',
            'expires_at' => $expires->format('Y-m-d H:i:s.u'), 'created_at' => $now->format('Y-m-d H:i:s.u'),
        ]);
    }

    $handler = app(SalesAuthorizationRetentionHandler::class);
    expect($handler->dispose(1, HeldSubjects::none(), $now, 500)->count)->toBe(1)
        ->and($handler->dispose(1, HeldSubjects::none(), $now, 500)->count)->toBe(0)
        ->and(DB::table('pos_authorizations')->pluck('ulid')->all())->toBe([str_pad('new', 26, '0')]);
});
