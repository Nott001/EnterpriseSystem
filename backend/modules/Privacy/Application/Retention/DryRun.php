<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Retention;

/** POST /privacy/retention/dry-run: the same counts the real run will dispose, without changing data. */
final readonly class DryRun
{
    public function __construct(private RunRetention $runner) {}

    public function handle(): RetentionRunResult
    {
        return $this->runner->run(true);
    }
}
