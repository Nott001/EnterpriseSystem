<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Payroll\Domain\RuleSets\StandardRuleSets;
use Tests\Support\SignsIn;

uses(SignsIn::class);

/** MySQL JSON reorders object keys; compare definitions with keys sorted. */
function canonical(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }
    if (! array_is_list($value)) {
        ksort($value);
    }

    return array_map(canonical(...), $value);
}

function ruleSetId(string $code, int $version = 1): string
{
    return (string) DB::table('pay_rule_sets')->where('code', $code)->where('version', $version)->value('ulid');
}

it('lists the seeded rule sets for managers and the Auditor', function (string $role): void {
    $this->signInAs([$role]);

    $this->getJson('/api/v1/payroll/rule-sets')->assertOk()
        ->assertJsonPath('data.*.code', ['LEGACY_2019', 'LEGACY_2019_TABLE', 'PH_2025', 'PH_2025_MONTHLY'])
        ->assertJsonPath('data.2.periods_per_year', 24)
        ->assertJsonPath('data.3.periods_per_year', 12)
        ->assertJsonPath('data.0.status', 'active')
        ->assertJsonPath('data.0.created_by.display_name', 'System')
        ->assertJsonMissingPath('data.0.definition');
    $shown = $this->getJson('/api/v1/payroll/rule-sets/'.ruleSetId('PH_2025'))->assertOk()
        ->assertJsonPath('data.editable', false)->assertHeader('ETag')->json('data');
    expect($shown['definition'])->toEqual(StandardRuleSets::definition('PH_2025'));
})->with(['PAYROLL_APPROVER', 'AUDITOR', 'PAYROLL_OFFICER']);

it('refuses rule-set reads without a payroll permission', function (): void {
    $this->signInAs(['HR']);
    $this->getJson('/api/v1/payroll/rule-sets')->assertForbidden();
});

it('refuses rule-set writes without payroll.rules.manage', function (string $role): void {
    $this->signInAs([$role]);
    $this->postJson('/api/v1/payroll/rule-sets', ['from_id' => ruleSetId('PH_2025')])->assertForbidden();
})->with(['AUDITOR', 'PAYROLL_OFFICER']);

it('clones to the next version of the same code, or to version 1 of a new code (ADR 034 item 13)', function (): void {
    $this->signInAs(['PAYROLL_APPROVER']);

    $this->postJson('/api/v1/payroll/rule-sets', ['from_id' => ruleSetId('PH_2025')])->assertCreated()
        ->assertJsonPath('data.code', 'PH_2025')->assertJsonPath('data.version', 2)->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.effective_from', null)->assertJsonPath('data.editable', true)
        ->assertJsonPath('data.definition', fn (array $d) => canonical($d) === canonical(StandardRuleSets::definition('PH_2025')));
    $this->postJson('/api/v1/payroll/rule-sets', ['from_id' => ruleSetId('PH_2025'), 'code' => 'PH_2026', 'name' => 'Philippines 2026'])->assertCreated()
        ->assertJsonPath('data.code', 'PH_2026')->assertJsonPath('data.version', 1)->assertJsonPath('data.name', 'Philippines 2026');
    $this->postJson('/api/v1/payroll/rule-sets', ['from_id' => ruleSetId('PH_2025'), 'code' => 'LEGACY_2019'])->assertStatus(409)
        ->assertJsonPath('errors.code.0', 'Another rule set already uses this code.');

    expect(DB::table('aud_logs')->where('action', 'pay_rule_set.cloned')->count())->toBe(2);
});

it('creates a new draft from a definition, which needs a new code', function (): void {
    $this->signInAs(['PAYROLL_APPROVER']);
    $definition = StandardRuleSets::definition('LEGACY_2019');

    $this->postJson('/api/v1/payroll/rule-sets', ['code' => 'CUSTOM', 'name' => 'Custom', 'definition' => $definition])->assertCreated()
        ->assertJsonPath('data.version', 1)->assertJsonPath('data.definition', fn (array $d) => canonical($d) === canonical($definition));
    $this->postJson('/api/v1/payroll/rule-sets', ['name' => 'No code'])->assertStatus(422)
        ->assertJsonPath('errors.code.0', 'Enter a code.')->assertJsonPath('errors.definition.0', 'Enter the rule set definition.');
    $this->postJson('/api/v1/payroll/rule-sets', ['code' => 'bad code', 'name' => 'x', 'definition' => $definition])->assertStatus(422)
        ->assertJsonValidationErrors('code');
    $this->postJson('/api/v1/payroll/rule-sets', ['code' => 'X', 'name' => 'x', 'definition' => $definition, 'status' => 'active'])->assertStatus(422)
        ->assertJsonPath('errors.status.0', 'This field is not allowed.');
});

it('rejects a definition that skips the 32% band or whose bases do not chain (acceptance 2)', function (): void {
    $this->signInAs(['PAYROLL_APPROVER']);
    $definition = StandardRuleSets::definition('LEGACY_2019'); // TRAIN 2018: 0, 20, 25, 30, 32 and 35 %
    $skipped = $definition;
    array_splice($skipped['tax']['table'], 4, 1); // drops the 32 % band, leaving a gap before the 35 % band
    $badBase = $definition;
    $badBase['tax']['table'][3]['base'] += 100;

    $this->postJson('/api/v1/payroll/rule-sets', ['code' => 'SKIPPED', 'name' => 'Skipped', 'definition' => $skipped])->assertStatus(422)
        ->assertJsonPath('code', 'RULESET_NON_MONOTONIC')->assertJsonStructure(['errors' => ['definition.tax.table.4.over']]);
    $this->postJson('/api/v1/payroll/rule-sets', ['code' => 'BADBASE', 'name' => 'Bad base', 'definition' => $badBase])->assertStatus(422)
        ->assertJsonPath('code', 'RULESET_NON_MONOTONIC')->assertJsonStructure(['errors' => ['definition.tax.table.3.base']]);
    $this->postJson('/api/v1/payroll/rule-sets', ['code' => 'BADRATE', 'name' => 'Bad rate', 'definition' => $definition + ['extra' => 1]])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['definition.extra']]);
});

it('edits drafts only, with If-Match', function (): void {
    $this->signInAs(['PAYROLL_APPROVER']);
    $draft = $this->postJson('/api/v1/payroll/rule-sets', ['from_id' => ruleSetId('PH_2025')])->json('data');
    $definition = $draft['definition'];
    $definition['pagibig']['cap'] = 15000;

    $this->patchJson("/api/v1/payroll/rule-sets/{$draft['id']}", ['name' => 'Renamed'])->assertStatus(428);
    $this->patchJson("/api/v1/payroll/rule-sets/{$draft['id']}", ['name' => 'Renamed'], ['If-Match' => '"stale"'])->assertStatus(412);
    $updated = $this->patchJson("/api/v1/payroll/rule-sets/{$draft['id']}", ['name' => 'Renamed', 'definition' => $definition], ['If-Match' => $draft['etag']])
        ->assertOk()->assertJsonPath('data.name', 'Renamed')->json('data');
    expect($updated['definition']['pagibig'])->toEqual($definition['pagibig'])->and($updated['etag'])->not->toBe($draft['etag']);

    $active = $this->getJson('/api/v1/payroll/rule-sets/'.ruleSetId('PH_2025'))->json('data');
    $this->patchJson("/api/v1/payroll/rule-sets/{$active['id']}", ['name' => 'Nope'], ['If-Match' => $active['etag']])->assertStatus(409)
        ->assertJsonPath('code', 'RULESET_NOT_EDITABLE');
    expect(DB::table('aud_logs')->where('action', 'pay_rule_set.updated')->where('subject_ulid', $draft['id'])->count())->toBe(1);
});

it('activates with re-auth and retires the previous version of the code (ADR 034 item 12)', function (): void {
    $this->signInAs(['PAYROLL_APPROVER']);
    $draft = $this->postJson('/api/v1/payroll/rule-sets', ['from_id' => ruleSetId('PH_2025')])->json('data');

    $this->postJson("/api/v1/payroll/rule-sets/{$draft['id']}/activate", ['effective_from' => '2027-01-01'])->assertStatus(401)
        ->assertJsonPath('code', 'REAUTH_REQUIRED');
    $this->satisfyReauth();
    $this->postJson("/api/v1/payroll/rule-sets/{$draft['id']}/activate", ['effective_from' => '01/01/2027'])->assertStatus(422);
    $this->postJson("/api/v1/payroll/rule-sets/{$draft['id']}/activate", ['effective_from' => '2027-01-01'])->assertOk()
        ->assertJsonPath('data.status', 'active')->assertJsonPath('data.effective_from', '2027-01-01')
        ->assertJsonPath('data.activated_by.id', fn ($id) => is_string($id) && strlen($id) === 26);
    $this->postJson("/api/v1/payroll/rule-sets/{$draft['id']}/activate", ['effective_from' => '2027-01-01'])->assertStatus(409)
        ->assertJsonPath('code', 'RULESET_NOT_EDITABLE');

    expect(DB::table('pay_rule_sets')->where('code', 'PH_2025')->orderBy('version')->pluck('status')->all())->toBe(['retired', 'active'])
        ->and(DB::table('aud_logs')->whereIn('action', ['pay_rule_set.activated', 'pay_rule_set.retired'])->count())->toBe(2);
});
