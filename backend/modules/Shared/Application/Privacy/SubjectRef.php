<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

use InvalidArgumentException;

/** Who a privacy request is about: an employee, a user account, or both. */
final readonly class SubjectRef
{
    public function __construct(
        public ?string $employeeUlid = null,
        public ?string $userUlid = null,
    ) {
        if (($employeeUlid === null || $employeeUlid === '') && ($userUlid === null || $userUlid === '')) {
            throw new InvalidArgumentException('A subject reference needs an employee ULID or a user ULID.');
        }
    }
}
