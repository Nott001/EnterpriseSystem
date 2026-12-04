<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:DATA-08');

it('lists active users as acknowledged or pending for a notice version', function (): void {
    $dpo = $this->signInAs(['ADMIN']);
    $signed = $this->makeUser(['CASHIER'], ['display_name' => 'Signed Sam']);
    $pending = $this->makeUser(['CASHIER'], ['display_name' => 'Pending Pat']);
    $gone = $this->makeUser(['CASHIER'], ['display_name' => 'Gone Gil', 'status' => 'disabled']);
    DB::table('prv_acknowledgments')->insert(['user_ulid' => $signed->ulid, 'notice_version' => 3, 'acknowledged_at' => '2026-12-01 01:00:00.000000', 'ip' => '203.0.113.5']);

    $rows = collect($this->getJson('/api/v1/privacy/acknowledgments?filter[notice_version]=3')->assertOk()->json('data'))->keyBy('user_id');

    expect($rows[$signed->ulid])->toMatchArray(['display_name' => 'Signed Sam', 'status' => 'acknowledged', 'acknowledged_at' => '2026-12-01T01:00:00.000Z'])
        ->and($rows[$pending->ulid])->toMatchArray(['status' => 'pending', 'acknowledged_at' => null])
        ->and($rows->has($gone->ulid))->toBeFalse()
        ->and($rows[$signed->ulid])->not->toHaveKey('ip');
});

it('needs a notice version and the privacy permission', function (): void {
    $this->signInAs(['ADMIN']);
    $this->getJson('/api/v1/privacy/acknowledgments')->assertStatus(400);

    $this->flushSession();
    $this->signInAs(['TEST_AUDITOR']);
    $this->getJson('/api/v1/privacy/acknowledgments?filter[notice_version]=1')->assertForbidden();
});
