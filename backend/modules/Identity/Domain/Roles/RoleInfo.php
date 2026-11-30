<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Roles;

final readonly class RoleInfo
{
    public function __construct(
        public string $code,
        public bool $isPrivileged,
        public bool $requiresMfa,
    ) {}
}
