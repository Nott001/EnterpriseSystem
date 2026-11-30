<?php

declare(strict_types=1);

namespace Modules\Reporting\Application;

/** The framework's failed_jobs table, as a count for the System widget. */
interface FailedJobs
{
    public function count(): int;
}
