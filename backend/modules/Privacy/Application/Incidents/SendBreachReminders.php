<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Incidents;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Privacy\Database\Seeders\RetentionRulesSeeder;
use Modules\Privacy\Domain\Incident;
use Modules\Privacy\Infrastructure\Incidents\IncidentStore;
use Modules\Privacy\Infrastructure\Mail\BreachReminderMail;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;

/**
 * `privacy:breach-reminders` (ADR 037 item 23): for each open breach without an NPC notification, the latest due
 * reminder is sent once, as an alert-level log record (Spec 13 routes it to SNS) and a mail to `privacy.manage`.
 */
final readonly class SendBreachReminders
{
    public function __construct(
        private IncidentStore $store,
        private UserDirectory $users,
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function __invoke(): int
    {
        $sent = 0;
        $now = $this->clock->now();
        foreach ($this->store->awaitingNpc() as $incident) {
            $discovered = new DateTimeImmutable((string) $incident->discovered_at, new DateTimeZone('UTC'));
            $action = Incident::reminderDue($now->getTimestamp() - $discovered->getTimestamp());
            if ($action === null || $this->store->hasEvent((int) $incident->id, $action)) {
                continue;
            }
            $deadline = new DateTimeImmutable((string) $incident->npc_deadline_at, new DateTimeZone('UTC'));
            $hoursLeft = max(0, intdiv($deadline->getTimestamp() - $now->getTimestamp(), 3600));
            $this->transactions->run(function () use ($incident, $action, $now, $hoursLeft): void {
                $this->store->event((int) $incident->id, RetentionRulesSeeder::SYSTEM_ACTOR, $action, $hoursLeft > 0 ? "Reminder sent: {$hoursLeft} hours left." : 'Overdue alert sent.', $now);
            });
            Log::alert('Privacy alert BREACH_NPC_REMINDER', ['privacy_alert' => 'BREACH_NPC_REMINDER', 'incident_ulid' => $incident->ulid, 'hours_left' => $hoursLeft]);
            $recipients = $this->users->emails(array_keys($this->users->withAnyPermission(['privacy.manage'])));
            foreach ($recipients as $email) {
                Mail::to($email)->send(new BreachReminderMail((string) $incident->ulid, $deadline->format('Y-m-d H:i'), $hoursLeft));
            }
            $sent++;
        }

        return $sent;
    }
}
