<?php

declare(strict_types=1);

use Modules\Privacy\Domain\Incident;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

pest()->group('control:DATA-06');

it('sets the NPC deadline 72 hours after discovery for a breach only', function (): void {
    $at = new DateTimeImmutable('2026-12-01T03:15:00Z');

    expect(Incident::deadline($at, true)?->format(DATE_ATOM))->toBe('2026-12-04T03:15:00+00:00')
        ->and(Incident::deadline($at, false))->toBeNull();
});

it('names the reminder that is due at each age', function (int $hours, ?string $due): void {
    expect(Incident::reminderDue($hours * 3600))->toBe($due);
})->with([[23, null], [24, 'reminder_24h'], [47, 'reminder_24h'], [48, 'reminder_48h'], [66, 'reminder_66h'], [72, 'overdue'], [90, 'overdue']]);

it('needs root cause, corrective actions and lessons learned to close', function (): void {
    expect(fn () => Incident::assertClosable(['root_cause' => 'x', 'corrective_actions' => '', 'lessons_learned' => 'z', 'is_personal_data_breach' => false]))
        ->toThrow(DomainRuleViolation::class);
    expect(Incident::assertClosable(['root_cause' => 'x', 'corrective_actions' => 'y', 'lessons_learned' => 'z', 'is_personal_data_breach' => false]))->toBeNull();
});

it('needs the notification times, or a reason, to close a breach', function (): void {
    $base = ['root_cause' => 'x', 'corrective_actions' => 'y', 'lessons_learned' => 'z', 'is_personal_data_breach' => true];

    expect(fn () => Incident::assertClosable($base))->toThrow(DomainRuleViolation::class);
    expect(fn () => Incident::assertClosable($base + ['npc_notified_at' => '2026-12-02']))->toThrow(DomainRuleViolation::class);
    expect(Incident::assertClosable($base + ['npc_notified_at' => '2026-12-02', 'subjects_notified_at' => '2026-12-02']))->toBeNull();
    expect(Incident::assertClosable($base + ['npc_notified_at' => '2026-12-02', 'subjects_not_notified_reason' => 'Data was encrypted']))->toBeNull();
});
