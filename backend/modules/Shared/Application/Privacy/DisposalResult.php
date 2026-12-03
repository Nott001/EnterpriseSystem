<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

use InvalidArgumentException;

/** How many rows one retention handler disposed of, and how. */
final readonly class DisposalResult
{
    public function __construct(
        public int $count,
        public string $action,
    ) {
        if ($count < 0) {
            throw new InvalidArgumentException('A disposal count cannot be negative.');
        }
    }

    public static function none(string $action): self
    {
        return new self(0, $action);
    }
}
