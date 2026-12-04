<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Modules\Settings\Application\SettingsGroupStore;
use Modules\Settings\Contracts\Events\SettingsChanged;
use Modules\Settings\Tests\Feature\Http\Support;
use Tests\Support\SignsIn;

uses(SignsIn::class);

/** @param array<string, mixed> $values */
function patchSettings(mixed $test, string $group, array $values, ?string $etag = null): TestResponse
{
    return $test->withHeader('If-Match', $etag ?? Support::etag($group))
        ->patchJson('/api/v1/settings/'.$group, ['values' => $values]);
}

beforeEach(function (): void {
    $this->admin = $this->signInAs(['ADMIN']);
    $this->satisfyReauth();
});

it('answers 422 with errors.idle_minutes for 31', function (): void {
    patchSettings($this, 'security', ['idle_minutes' => 31])
        ->assertUnprocessable()
        ->assertJsonPath('errors.idle_minutes.0', 'Must be between 5 and 30.');

    expect(DB::table('sys_settings')->count())->toBe(0);
});

it('reports every field error at once', function (): void {
    patchSettings($this, 'security', ['idle_minutes' => 31, 'lockout_threshold' => 'five', 'mfa_extra_roles' => ['ADMIN']])
        ->assertUnprocessable()
        ->assertJsonStructure(['errors' => ['idle_minutes', 'lockout_threshold', 'mfa_extra_roles']]);
});

it('answers 428 without If-Match and 412 with a stale ETag', function (): void {
    $this->patchJson('/api/v1/settings/security', ['values' => ['idle_minutes' => 10]])
        ->assertStatus(428);

    $stale = Support::etag('security');
    patchSettings($this, 'security', ['idle_minutes' => 10])->assertOk();

    patchSettings($this, 'security', ['idle_minutes' => 20], $stale)
        ->assertStatus(412)
        ->assertJsonPath('detail', 'Someone else changed these settings. Reload to see them.');
});

it('saves, audits settings.updated with before/after, and the next request reads the new value', function (): void {
    Event::fake([SettingsChanged::class]);

    $response = patchSettings($this, 'security', ['idle_minutes' => 10, 'lockout_threshold' => 5])
        ->assertOk()
        ->assertJsonPath('data.values.idle_minutes', 10);
    $etag = Support::etag('security');
    $response->assertHeader('ETag', $etag)->assertJsonPath('meta.etag', $etag);

    $row = DB::table('sys_settings')->where('group', 'security')->where('key', 'idle_minutes')->first();
    expect($row->value)->toBe('10')->and($row->version)->toBe(1)->and($row->updated_by)->toBe($this->admin->ulid);
    // lockout_threshold was unchanged (the default), so nothing was stored for it.
    expect(DB::table('sys_settings')->where('key', 'lockout_threshold')->exists())->toBeFalse();

    $audit = Support::auditRows('settings.updated');
    expect($audit)->toHaveCount(1);
    expect($audit[0]->subject_type)->toBe('settings.security')->and($audit[0]->subject_ulid)->toBeNull();
    expect(json_decode($audit[0]->changes, true))->toEqual(['before' => ['idle_minutes' => 15], 'after' => ['idle_minutes' => 10]]);

    Event::assertDispatched(SettingsChanged::class, fn (SettingsChanged $e) => $e->group === 'security' && $e->key === 'idle_minutes');
    Event::assertDispatchedTimes(SettingsChanged::class, 1);

    $this->getJson('/api/v1/settings/security')->assertOk()->assertJsonPath('data.values.idle_minutes', 10);
    patchSettings($this, 'security', ['idle_minutes' => 12])->assertOk();
    expect(DB::table('sys_settings')->where('key', 'idle_minutes')->value('version'))->toBe(2);
});

it('answers 200 without writing or auditing when nothing changes', function (): void {
    patchSettings($this, 'regional', ['timezone' => 'Asia/Manila'])->assertOk();

    expect(DB::table('sys_settings')->count())->toBe(0)
        ->and(Support::auditRows('settings.updated'))->toBe([]);
});

it('two saves with the same ETag: one 200, one 412', function (): void {
    $etag = Support::etag('company');

    patchSettings($this, 'company', ['legal_name' => 'Acme Trading'], $etag)->assertOk();
    patchSettings($this, 'company', ['trade_name' => 'Acme'], $etag)
        ->assertStatus(412)
        ->assertJsonPath('code', 'ETAG_MISMATCH');

    expect(DB::table('sys_settings')->where('key', 'trade_name')->exists())->toBeFalse();
});

it('rejects unknown keys and a PAN in receipt_footer', function (): void {
    patchSettings($this, 'company', ['colour' => 'red', 'receipt_footer' => 'Card 4111 1111 1111 1111 thanks'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.colour.0', 'This field is not allowed.')
        ->assertJsonPath('errors.receipt_footer.0', 'This looks like a card number. Remove it.');

    $this->withHeader('If-Match', Support::etag('company'))
        ->patchJson('/api/v1/settings/company', ['values' => ['legal_name' => 'X'], 'extra' => 1])
        ->assertUnprocessable()
        ->assertJsonPath('errors.extra.0', 'This field is not allowed.');

    $this->withHeader('If-Match', Support::etag('company'))
        ->patchJson('/api/v1/settings/company', ['values' => []])
        ->assertUnprocessable()
        ->assertJsonStructure(['errors' => ['values']]);
});

it('refuses read-only keys', function (): void {
    patchSettings($this, 'company', ['logo_key' => 'media/company/x.png'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.logo_key.0', "This setting can't be changed here.");
});

it('normalises a TIN 123-456-789 to 123456789 and rejects 12345678', function (): void {
    patchSettings($this, 'company', ['tin' => ' 123-456 789 '])
        ->assertOk()
        ->assertJsonPath('data.values.tin', '123456789');

    patchSettings($this, 'company', ['tin' => '12345678'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.tin.0', 'TIN must be 9 or 12 digits.');
});

it('trims strings and lets an empty string clear an optional field', function (): void {
    patchSettings($this, 'company', ['trade_name' => '  Acme  '])->assertOk()->assertJsonPath('data.values.trade_name', 'Acme');
    patchSettings($this, 'company', ['trade_name' => ''])->assertOk()->assertJsonPath('data.values.trade_name', '');
    patchSettings($this, 'company', ['legal_name' => '   '])
        ->assertUnprocessable()->assertJsonPath('errors.legal_name.0', 'Required.');
});

it('saves the optional MFA roles list', function (): void {
    patchSettings($this, 'security', ['mfa_extra_roles' => ['CASHIER']])
        ->assertOk()
        ->assertJsonPath('data.values.mfa_extra_roles', ['CASHIER']);
});

it('redacts the DPO name and contact in the audit row', function (): void {
    patchSettings($this, 'privacy', ['dpo_name' => 'Juana Dela Cruz', 'npc_registration_no' => 'NPC-001'])->assertOk();

    $changes = json_decode(Support::auditRows('settings.updated')[0]->changes, true);
    expect($changes['before']['npc_registration_no'])->toBe('')->and($changes['after']['npc_registration_no'])->toBe('NPC-001');
    expect(array_keys($changes['after']))->toContain('dpo_name');
    expect(json_encode($changes))->not->toContain('Juana');
});

it('needs re-auth to save', function (): void {
    $this->flushSession();
    $this->signInAs(['ADMIN']);
    patchSettings($this, 'security', ['idle_minutes' => 10])->assertUnauthorized()->assertJsonPath('code', 'REAUTH_REQUIRED');
});

it('needs settings.manage to save', function (): void {
    $this->flushSession();
    $this->signInAs(['TEST_AUDITOR']);
    $this->satisfyReauth();
    patchSettings($this, 'security', ['idle_minutes' => 10])->assertForbidden();
});

it('answers 412 and writes nothing when a versioned write loses a race', function (): void {
    DB::table('sys_settings')->insert([
        'group' => 'security', 'key' => 'lockout_threshold', 'value' => '6', 'version' => 1, 'updated_at' => '2026-11-30 00:00:00.000000',
    ]);
    $etag = Support::etag('security');
    // Another admin's save lands between our lock-free ETag read and our write: the row's version moves on.
    $real = app(SettingsGroupStore::class);
    app()->instance(SettingsGroupStore::class, new class($real) implements SettingsGroupStore
    {
        public function __construct(private SettingsGroupStore $real) {}

        public function rows(string $group, bool $lock = false): array
        {
            return $this->real->rows($group, $lock);
        }

        public function update(string $group, string $key, string $json, int $expectedVersion, ?string $updatedBy, DateTimeImmutable $at): bool
        {
            DB::table('sys_settings')->where('group', $group)->where('key', $key)->increment('version');

            return $this->real->update($group, $key, $json, $expectedVersion, $updatedBy, $at);
        }

        public function insert(string $group, string $key, string $json, ?string $updatedBy, DateTimeImmutable $at): bool
        {
            return $this->real->insert($group, $key, $json, $updatedBy, $at);
        }
    });

    patchSettings($this, 'security', ['idle_minutes' => 10, 'lockout_threshold' => 4], $etag)
        ->assertStatus(412)
        ->assertJsonPath('detail', 'Someone else changed these settings. Reload to see them.');

    expect(DB::table('sys_settings')->where('key', 'idle_minutes')->exists())->toBeFalse()
        ->and(DB::table('sys_settings')->where('key', 'lockout_threshold')->value('value'))->toBe('6')
        ->and(Support::auditRows('settings.updated'))->toBe([]);
});

it('answers 412 when another writer created the row first', function (): void {
    $etag = Support::etag('company');
    $real = app(SettingsGroupStore::class);
    app()->instance(SettingsGroupStore::class, new class($real) implements SettingsGroupStore
    {
        public function __construct(private SettingsGroupStore $real) {}

        public function rows(string $group, bool $lock = false): array
        {
            return $this->real->rows($group, $lock);
        }

        public function update(string $group, string $key, string $json, int $expectedVersion, ?string $updatedBy, DateTimeImmutable $at): bool
        {
            return $this->real->update($group, $key, $json, $expectedVersion, $updatedBy, $at);
        }

        public function insert(string $group, string $key, string $json, ?string $updatedBy, DateTimeImmutable $at): bool
        {
            $this->real->insert($group, $key, '"Theirs"', null, $at);

            return $this->real->insert($group, $key, $json, $updatedBy, $at);
        }
    });

    patchSettings($this, 'company', ['trade_name' => 'Ours'], $etag)->assertStatus(412);
});
