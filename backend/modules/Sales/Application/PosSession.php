<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Illuminate\Auth\AuthenticationException;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\TerminalSummary;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\Contracts\SessionTerminal;
use Modules\Identity\Contracts\UserIdentity;

/**
 * The signed-in user and the terminal bound to their session (spec 09 §2). The terminal is re-checked on every
 * use: an unassigned or deactivated terminal is unbound and refused (AC-03).
 */
final readonly class PosSession
{
    public function __construct(
        private CurrentUser $current,
        private SessionTerminal $sessionTerminal,
        private CatalogReader $catalog,
    ) {}

    public function user(): UserIdentity
    {
        return $this->current->identity() ?? throw new AuthenticationException;
    }

    public function can(string $permission): bool
    {
        return $this->current->can($permission);
    }

    public function terminal(): TerminalSummary
    {
        if ($this->user()->employeeUlid === null) {
            $this->sessionTerminal->clear();
            throw SalesErrors::employeeNotLinked();
        }
        $ulid = $this->sessionTerminal->current() ?? throw SalesErrors::terminalNotSelected();
        $terminal = $this->usable($ulid);
        if ($terminal === null) {
            $this->sessionTerminal->clear();
            throw SalesErrors::terminalNotAssigned();
        }

        return $terminal;
    }

    /** The terminal when it exists, is active and the user is assigned to it. */
    public function usable(string $terminalUlid): ?TerminalSummary
    {
        $terminal = $this->catalog->terminal($terminalUlid);

        return $terminal !== null && $terminal->active && $this->catalog->isAssigned($terminalUlid, $this->user()->ulid) ? $terminal : null;
    }

    public function boundUlid(): ?string
    {
        return $this->sessionTerminal->current();
    }

    public function bind(string $terminalUlid): void
    {
        $this->sessionTerminal->bind($terminalUlid);
    }

    public function unbind(): void
    {
        $this->sessionTerminal->clear();
    }
}
