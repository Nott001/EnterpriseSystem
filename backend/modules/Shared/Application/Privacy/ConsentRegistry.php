<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

/** Records and reads consent. Implemented by Privacy; Employees records the photo consent. */
interface ConsentRegistry
{
    /** @param  array<string, string|int|null>  $evidence */
    public function give(string $employeeUlid, string $purpose, array $evidence): void;

    public function active(string $employeeUlid, string $purpose): bool;
}
