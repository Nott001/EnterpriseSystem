<?php

declare(strict_types=1);

namespace Modules\Employees\Contracts;

/** An employee as other modules see them: identity and placement only, never personal or pay data. */
final readonly class EmployeeSummary
{
    public function __construct(
        public string $ulid,
        public string $employeeNo,
        public string $displayName,
        public string $status,
        public ?string $departmentName,
        public ?string $positionTitle,
    ) {}
}
