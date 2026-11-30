<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Console;

use Illuminate\Contracts\Session\Session;
use Modules\Identity\Application\Auth\MfaLoginService;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Shared\Domain\Clock;

/** Testing only: one MFA verification for a pending sign-in, for MfaRaceTest. */
final class TestMfaCommand extends AuthRaceTestCommand
{
    protected $signature = 'identity:test-mfa {userId} {code} {--start-at=} {--now=}';

    protected $description = 'Testing only: verify one MFA code.';

    protected function prepare(Session $session): void
    {
        $now = $this->laravel->make(Clock::class)->now()->getTimestamp();
        $session->put(SessionKeys::STAGE, SessionStage::PendingMfa->value);
        $session->put(SessionKeys::PENDING_USER_ID, (int) $this->text('userId'));
        $session->put(SessionKeys::STARTED_AT, $now);
        $session->put(SessionKeys::LAST_ACTIVITY_AT, $now);
    }

    protected function attempt(Session $session): string
    {
        return $this->laravel->make(MfaLoginService::class)->verify($session, $this->text('code'))->value;
    }
}
