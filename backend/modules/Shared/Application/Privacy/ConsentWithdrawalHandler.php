<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

/** A module's reaction when a consent purpose is withdrawn. */
interface ConsentWithdrawalHandler
{
    public function purpose(): string;

    public function withdrawn(string $employeeUlid): void;
}
