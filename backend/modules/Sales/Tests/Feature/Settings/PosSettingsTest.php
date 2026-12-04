<?php

declare(strict_types=1);

use Tests\Support\SignsIn;

uses(SignsIn::class);

// ADR 030 item 10: the pos settings group, its defaults and bounds; settings.read reads it, only settings.manage writes.

it('serves the pos group with its defaults to settings readers', function (): void {
    $this->signInAs(['TEST_AUDITOR']);
    $this->getJson('/api/v1/settings/pos')->assertOk()
        ->assertJsonPath('data.values.variance_threshold_centavos', 10_000)->assertJsonPath('data.values.refund_window_days', 7)
        ->assertJsonPath('data.values.bir_accredited', false)->assertJsonPath('data.values.ptu_number', '');
    $this->satisfyReauth();
    $this->patchJson('/api/v1/settings/pos', ['values' => ['refund_window_days' => 3]], ['If-Match' => '"x"'])->assertForbidden();

    $this->flushSession();
    $this->signInAs(['CASHIER']);
    $this->getJson('/api/v1/settings/pos')->assertForbidden();
});

it('keeps pos values within their bounds', function (): void {
    $this->signInAs(['ADMIN']);
    $this->satisfyReauth();
    $etag = fn () => $this->getJson('/api/v1/settings/pos')->headers->get('ETag');

    $this->patchJson('/api/v1/settings/pos', ['values' => ['variance_threshold_centavos' => 1_000_001]], ['If-Match' => $etag()])->assertStatus(422);
    $this->patchJson('/api/v1/settings/pos', ['values' => ['refund_window_days' => 91]], ['If-Match' => $etag()])->assertStatus(422);
    $this->patchJson('/api/v1/settings/pos', ['values' => ['ptu_number' => 'PTU<script>']], ['If-Match' => $etag()])->assertStatus(422);
    $this->patchJson('/api/v1/settings/pos', ['values' => ['variance_threshold_centavos' => 0, 'refund_window_days' => 90, 'ptu_number' => 'FP-0123/2026']], ['If-Match' => $etag()])
        ->assertOk()->assertJsonPath('data.values.refund_window_days', 90);
});
