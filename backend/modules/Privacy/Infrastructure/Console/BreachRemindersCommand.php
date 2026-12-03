<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\Privacy\Application\Incidents\SendBreachReminders;

/** Every five minutes (ADR 037 item 23). */
final class BreachRemindersCommand extends Command
{
    protected $signature = 'privacy:breach-reminders';

    protected $description = 'Send the 24/48/66-hour NPC reminders and the 72-hour overdue alert for open personal data breaches.';

    public function handle(SendBreachReminders $send): int
    {
        $this->info('Reminders sent: '.$send());

        return self::SUCCESS;
    }
}
