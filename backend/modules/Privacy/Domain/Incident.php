<?php

declare(strict_types=1);

namespace Modules\Privacy\Domain;

use DateTimeImmutable;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** Incident and breach rules (spec 12 §2.1 item 6, ADR 037 items 21–23). */
final class Incident
{
    public const CATEGORIES = ['security', 'privacy', 'availability', 'other'];

    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    public const NPC_HOURS = 72;

    /** Hours after discovery => the reminder event; the last one is the overdue alert. */
    public const REMINDERS = [72 => 'overdue', 66 => 'reminder_66h', 48 => 'reminder_48h', 24 => 'reminder_24h'];

    public static function deadline(DateTimeImmutable $discoveredAt, bool $breach): ?DateTimeImmutable
    {
        return $breach ? $discoveredAt->modify('+'.self::NPC_HOURS.' hours') : null;
    }

    /** The latest reminder due at this age (seconds since discovery), or null before the first. */
    public static function reminderDue(int $ageSeconds): ?string
    {
        foreach (self::REMINDERS as $hours => $action) {
            if ($ageSeconds >= $hours * 3600) {
                return $action;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $incident Stored values merged with the close request. */
    public static function assertClosable(array $incident): null
    {
        $missing = [];
        foreach (['root_cause', 'corrective_actions', 'lessons_learned'] as $field) {
            if (trim((string) ($incident[$field] ?? '')) === '') {
                $missing[$field] = ['Required to close an incident.'];
            }
        }
        if (($incident['is_personal_data_breach'] ?? false) === true) {
            if (empty($incident['npc_notified_at'])) {
                $missing['npc_notified_at'] = ['Record when the NPC was notified.'];
            }
            if (empty($incident['subjects_notified_at']) && trim((string) ($incident['subjects_not_notified_reason'] ?? '')) === '') {
                $missing['subjects_notified_at'] = ['Record when the data subjects were notified, or why they were not.'];
            }
        }
        if ($missing !== []) {
            throw new DomainRuleViolation('INCIDENT_NOT_CLOSABLE', 'Complete the closing fields first.', ['errors' => $missing]);
        }

        return null;
    }
}
