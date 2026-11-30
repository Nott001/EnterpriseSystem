<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Console;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Console\Command;
use Illuminate\Contracts\Session\Session;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\AppException;
use Modules\Shared\Domain\FrozenClock;

/**
 * Testing only (registered when APP_ENV=testing): base for the identity:test-* commands that the race tests
 * run in two processes. Waits for a shared start instant, freezes the clock and prints the outcome: the
 * login status, or the error code.
 */
abstract class AuthRaceTestCommand extends Command
{
    protected $hidden = true;

    public function isEnabled(): bool
    {
        return app()->environment('testing');
    }

    public function handle(): int
    {
        if (! $this->isEnabled()) {
            return self::FAILURE;
        }
        $now = $this->option('now');
        if (is_string($now) && $now !== '') {
            $this->laravel->instance(Clock::class, new FrozenClock(new \DateTimeImmutable($now)));
        }
        /** @var Session $session */
        $session = $this->laravel->make('session.store');
        $session->start();
        $this->prepare($session);

        $wait = (float) $this->option('start-at') - microtime(true);
        if ($wait > 0) {
            usleep((int) ($wait * 1_000_000));
        }
        try {
            $this->line($this->attempt($session));
        } catch (AppException $e) {
            $this->line($e->errorCode());
        } catch (AuthenticationException) {
            $this->line('UNAUTHENTICATED');
        }

        return self::SUCCESS;
    }

    protected function prepare(Session $session): void {}

    protected function text(string $argument): string
    {
        $value = $this->argument($argument);

        return is_string($value) ? $value : '';
    }

    abstract protected function attempt(Session $session): string;
}
