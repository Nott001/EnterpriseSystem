<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

use DateTimeImmutable;

/** Disposes of one retention category, in batches and idempotently. */
interface RetentionHandler
{
    public function category(): string;

    public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int;

    public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult;
}
