<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The reset link (AUTH-06). The token exists in clear only in this message. */
final class PasswordResetMail extends Mailable
{
    public function __construct(public readonly string $url, public readonly int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Reset your password');
    }

    public function content(): Content
    {
        return new Content(
            view: 'identity::mail.password-reset',
            text: 'identity::mail.password-reset-text',
            with: ['url' => $this->url, 'minutes' => $this->minutes, 'appName' => (string) config('app.name')],
        );
    }
}
