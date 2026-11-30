<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Console;

use Illuminate\Contracts\Session\Session;
use Modules\Identity\Application\Auth\LoginService;

/** Testing only: one password step, for LockoutRaceTest. */
final class TestLoginCommand extends AuthRaceTestCommand
{
    protected $signature = 'identity:test-login {username} {password} {--start-at=} {--now=}';

    protected $description = 'Testing only: attempt one sign-in.';

    protected function attempt(Session $session): string
    {
        return $this->laravel->make(LoginService::class)
            ->attempt($session, $this->text('username'), $this->text('password'), '10.0.0.2')->value;
    }
}
