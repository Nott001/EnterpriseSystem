<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Modules\Privacy\Infrastructure\Mail\BreachReminderMail;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;
use Tests\Support\SignsIn;

uses(SignsIn::class);

pest()->group('control:DATA-06', 'control:LOG-05');

beforeEach(function (): void {
    $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-01T03:00:00Z'));
    app()->instance(Clock::class, $this->clock);
    $this->dpo = $this->signInAs(['ADMIN'], ['email' => 'dpo@example.test']);
});

function newIncident(object $test, array $overrides = []): array
{
    return $test->postJson('/api/v1/privacy/incidents', array_merge([
        'title' => 'Payslip emailed to the wrong person',
        'category' => 'privacy',
        'severity' => 'high',
        'discovered_at' => '2026-12-01T03:00:00Z',
        'is_personal_data_breach' => true,
        'est_subjects' => 1,
        'data_affected' => 'One payslip for Juan Example',
    ], $overrides))->assertCreated()->json('data');
}

it('starts the 72-hour clock when a breach is recorded, audited without free text', function (): void {
    $incident = newIncident($this);

    expect($incident)->toMatchArray(['status' => 'open', 'is_personal_data_breach' => true, 'npc_deadline_at' => '2026-12-04T03:00:00.000Z']);
    $audit = (string) DB::table('aud_logs')->where('action', 'privacy.incident_recorded')->value('changes');
    expect($audit)->not->toContain('Juan')->not->toContain('wrong person');
});

it('recomputes the deadline when discovery moves, and needs a reason to clear the breach flag', function (): void {
    $incident = newIncident($this);
    $etag = fn () => $this->getJson("/api/v1/privacy/incidents/{$incident['id']}")->headers->get('ETag');

    $this->patchJson("/api/v1/privacy/incidents/{$incident['id']}", ['discovered_at' => '2026-11-30T03:00:00Z'], ['If-Match' => $etag()])
        ->assertOk()->assertJsonPath('data.npc_deadline_at', '2026-12-03T03:00:00.000Z');
    $this->patchJson("/api/v1/privacy/incidents/{$incident['id']}", ['is_personal_data_breach' => false], ['If-Match' => $etag()])
        ->assertUnprocessable()->assertJsonValidationErrors('reason', 'errors');
    $this->patchJson("/api/v1/privacy/incidents/{$incident['id']}", ['is_personal_data_breach' => false, 'reason' => 'No personal data'], ['If-Match' => $etag()])
        ->assertOk()->assertJsonPath('data.npc_deadline_at', null);
});

it('sends each reminder once at 24, 48 and 66 hours and the overdue one at 72', function (): void {
    Mail::fake();
    Log::spy();
    $incident = newIncident($this);
    $actions = fn () => DB::table('prv_incident_events')->where('action', 'like', 'reminder%')->orWhere('action', 'overdue')->orderBy('id')->pluck('action')->all();

    $this->clock->set(new DateTimeImmutable('2026-12-02T02:59:00Z'));
    $this->artisan('privacy:breach-reminders')->assertSuccessful();
    expect($actions())->toBe([]);

    $this->clock->set(new DateTimeImmutable('2026-12-02T03:00:00Z'));
    $this->artisan('privacy:breach-reminders')->assertSuccessful();
    $this->artisan('privacy:breach-reminders')->assertSuccessful();
    expect($actions())->toBe(['reminder_24h']);
    Mail::assertSent(BreachReminderMail::class, fn (BreachReminderMail $m) => $m->hasTo('dpo@example.test'));
    Mail::assertSent(BreachReminderMail::class, 1);

    foreach (['2026-12-03T03:00:00Z', '2026-12-03T21:00:00Z', '2026-12-04T03:00:00Z'] as $at) {
        $this->clock->set(new DateTimeImmutable($at));
        $this->artisan('privacy:breach-reminders')->assertSuccessful();
    }
    expect($actions())->toBe(['reminder_24h', 'reminder_48h', 'reminder_66h', 'overdue']);
    Log::shouldHaveReceived('alert')->with('Privacy alert BREACH_NPC_REMINDER', Mockery::on(fn ($c) => $c['incident_ulid'] === $incident['id'] && ! isset($c['title'])))->times(4);
});

it('stops reminding once the NPC was notified', function (): void {
    Mail::fake();
    $incident = newIncident($this);
    $etag = $this->getJson("/api/v1/privacy/incidents/{$incident['id']}")->headers->get('ETag');
    $this->patchJson("/api/v1/privacy/incidents/{$incident['id']}", ['npc_notified_at' => '2026-12-01T09:00:00Z'], ['If-Match' => $etag])->assertOk();

    $this->clock->set(new DateTimeImmutable('2026-12-05T00:00:00Z'));
    $this->artisan('privacy:breach-reminders')->assertSuccessful();

    Mail::assertNothingSent();
});

it('keeps incident details out of the reminder mail', function (): void {
    $incident = newIncident($this);
    $mail = new BreachReminderMail($incident['id'], '2026-12-04T03:00:00Z', 48);

    expect($mail->render())->toContain($incident['id'])->not->toContain('Juan')->not->toContain('wrong person');
});

it('adds timeline notes and closes only with root cause, actions, lessons and notifications', function (): void {
    $incident = newIncident($this);
    $this->postJson("/api/v1/privacy/incidents/{$incident['id']}/events", ['note' => 'Recipient confirmed deletion.'])->assertCreated();

    $this->postJson("/api/v1/privacy/incidents/{$incident['id']}/close", ['root_cause' => 'Autocomplete', 'corrective_actions' => 'Disable autocomplete', 'lessons_learned' => 'Check recipients'])
        ->assertUnprocessable()->assertJsonPath('code', 'INCIDENT_NOT_CLOSABLE');

    $closed = $this->postJson("/api/v1/privacy/incidents/{$incident['id']}/close", [
        'root_cause' => 'Autocomplete', 'corrective_actions' => 'Disable autocomplete', 'lessons_learned' => 'Check recipients',
        'npc_notified_at' => '2026-12-02T01:00:00Z', 'subjects_notified_at' => '2026-12-02T02:00:00Z',
    ])->assertOk()->json('data');

    expect($closed['status'])->toBe('closed')->and(collect($closed['events'])->pluck('action')->all())->toContain('note', 'closed');
});

it('rejects a card number in free text', function (): void {
    $this->postJson('/api/v1/privacy/incidents', [
        'title' => 'Card 4111 1111 1111 1111 seen', 'category' => 'security', 'severity' => 'low', 'discovered_at' => '2026-12-01T03:00:00Z',
    ])->assertUnprocessable()->assertJsonValidationErrors('title', 'errors');
});

it('lets a read-only role read but not write', function (): void {
    $incident = newIncident($this);
    $this->flushSession();
    $this->signInAs(['TEST_AUDITOR']);

    $this->getJson('/api/v1/privacy/incidents')->assertOk()->assertJsonPath('data.0.id', $incident['id']);
    $this->getJson("/api/v1/privacy/incidents/{$incident['id']}")->assertOk();
    $this->postJson('/api/v1/privacy/incidents', ['title' => 'x'])->assertForbidden();
});

it('shows open breach deadlines and DSAR counts in pending actions for privacy.manage', function (): void {
    newIncident($this);

    $widget = collect($this->getJson('/api/v1/dashboard')->assertOk()->json('data'))->firstWhere('key', 'pending_actions');
    $items = collect($widget['data']['items'])->keyBy('kind');

    expect($items['breach_npc_deadline']['count'])->toBe(1)
        ->and($items['breach_npc_deadline']['href'])->toBe('/privacy/center?tab=incidents');
});
