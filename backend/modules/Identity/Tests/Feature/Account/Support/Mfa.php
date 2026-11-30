<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature\Account\Support;

use Modules\Identity\Domain\Mfa\Totp;
use Modules\Identity\Infrastructure\Persistence\MfaRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Shared\Domain\Clock;

final class Mfa
{
    /** The TOTP code for the Clock's current step (plus an offset in steps). */
    public static function codeNow(string $secret, int $offsetSteps = 0): string
    {
        return app(Totp::class)->codeAt($secret, intdiv(app(Clock::class)->now()->getTimestamp(), Totp::PERIOD) + $offsetSteps);
    }

    /** A confirmed enrolment; returns the secret. */
    public static function enrol(UserRecord $user): string
    {
        $secret = app(Totp::class)->generateSecret();
        app(MfaRepository::class)->saveSecret($user->id, $secret);
        app(MfaRepository::class)->confirm($user->id, 1);

        return $secret;
    }
}
