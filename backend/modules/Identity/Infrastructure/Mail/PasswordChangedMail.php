<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells the account holder their password changed and every session was signed out (AUTH-06). */
final class PasswordChangedMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your password was changed');
    }

    public function content(): Content
    {
        return new Content(
            view: 'identity::mail.password-changed',
            text: 'identity::mail.password-changed-text',
            with: ['appName' => (string) config('app.name')],
        );
    }
}
