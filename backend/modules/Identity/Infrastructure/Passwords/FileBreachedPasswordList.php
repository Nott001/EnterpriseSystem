<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Passwords;

use Modules\Identity\Domain\Passwords\BreachedPasswordList;

/** The committed list in common-passwords.txt (ADR 017; see common-passwords.SOURCE.md). Loaded once. */
final class FileBreachedPasswordList implements BreachedPasswordList
{
    /** @var array<string, true>|null */
    private ?array $set = null;

    public function __construct(private readonly string $path = __DIR__.'/common-passwords.txt') {}

    public function contains(string $normalisedLowercase): bool
    {
        if ($this->set === null) {
            $lines = file($this->path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if ($lines === false) {
                throw new \RuntimeException('The breached-password list is missing.');
            }
            $this->set = array_fill_keys($lines, true);
        }

        return isset($this->set[$normalisedLowercase]);
    }
}
