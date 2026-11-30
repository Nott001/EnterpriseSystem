<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure;

use Modules\Identity\Contracts\UserAccountExtension;
use Modules\Identity\Contracts\UserAccountExtensionSlot;

final class InMemoryUserAccountExtensionSlot implements UserAccountExtensionSlot
{
    /** @var array<string, UserAccountExtension> */
    private array $extensions = [];

    public function register(UserAccountExtension $extension): void
    {
        if (isset($this->extensions[$extension->key()])) {
            throw new \LogicException("A user account extension with key {$extension->key()} is already registered.");
        }
        $this->extensions[$extension->key()] = $extension;
    }

    public function all(): array
    {
        return array_values($this->extensions);
    }
}
