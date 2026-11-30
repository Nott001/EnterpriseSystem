<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

final readonly class EmployeeSummary
{
    public function __construct(
        public string $ulid,
        public string $employeeNo,
        public string $displayName,
    ) {}
}
