<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Auth;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Session\Session;
use Modules\Identity\Contracts\SessionTerminal;

final readonly class SessionTerminalStore implements SessionTerminal
{
    public function __construct(private Container $container) {}

    public function current(): ?string
    {
        $value = $this->session()?->get(SessionKeys::TERMINAL_ULID);

        return is_string($value) ? $value : null;
    }

    public function bind(string $terminalUlid): void
    {
        $this->session()?->put(SessionKeys::TERMINAL_ULID, $terminalUlid);
    }

    public function clear(): void
    {
        $this->session()?->forget(SessionKeys::TERMINAL_ULID);
    }

    private function session(): ?Session
    {
        if (! $this->container->bound('session.store')) {
            return null;
        }

        /** @var Session */
        return $this->container->make('session.store');
    }
}
