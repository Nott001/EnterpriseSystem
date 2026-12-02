<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/**
 * The POS terminal bound to the signed-in session (spec 09 §2, ADR 030 item 5). Sales binds it after checking the
 * assignment; it ends with the session (logout, timeout). Never taken from the client.
 */
interface SessionTerminal
{
    public function current(): ?string;

    public function bind(string $terminalUlid): void;

    public function clear(): void;
}
