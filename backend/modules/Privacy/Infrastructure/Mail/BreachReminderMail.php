<?php

declare(strict_types=1);

namespace Modules\Privacy\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The 72-hour NPC clock reminder (ADR 037 item 23): the incident ID, deadline and a link, never its details. */
final class BreachReminderMail extends Mailable
{
    public function __construct(public readonly string $incidentUlid, public readonly string $deadlineIso, public readonly int $hoursLeft) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->hoursLeft > 0
            ? "Personal data breach: NPC notification due in {$this->hoursLeft} hours"
            : 'Personal data breach: NPC notification is overdue');
    }

    public function content(): Content
    {
        $url = rtrim((string) config('app.url'), '/').'/privacy/incidents/'.$this->incidentUlid;
        $lead = $this->hoursLeft > 0 ? "is due in {$this->hoursLeft} hours" : 'is overdue';
        $html = sprintf(
            '<p>The NPC notification for incident %1$s %2$s (deadline %3$s UTC).</p><p><a href="%4$s">Open the incident</a> in the Privacy Center.</p>',
            e($this->incidentUlid), e($lead), e($this->deadlineIso), e($url),
        );

        return new Content(htmlString: $html);
    }
}
