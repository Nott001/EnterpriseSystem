<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent to the previous address when an administrator changes an account's email. Names no address. */
final class EmailChangedMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'The email on your account was changed');
    }

    public function content(): Content
    {
        return new Content(
            view: 'identity::mail.email-changed',
            text: 'identity::mail.email-changed-text',
            with: ['appName' => (string) config('app.name')],
        );
    }
}
