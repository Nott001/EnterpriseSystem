<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

interface UserAccountExtensionSlot
{
    public function register(UserAccountExtension $extension): void;

    /** @return list<UserAccountExtension> */
    public function all(): array;
}
