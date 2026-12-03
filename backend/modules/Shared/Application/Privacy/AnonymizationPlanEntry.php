<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

use DateTimeImmutable;
use InvalidArgumentException;

/** What will happen to one category if the erasure request is approved. */
final readonly class AnonymizationPlanEntry
{
    public const ERASE = 'erase';

    public const BLOCK = 'block';

    public const HELD = 'held';

    public function __construct(
        public string $category,
        public string $outcome,
        public string $basis,
        public ?DateTimeImmutable $retainUntil = null,
    ) {
        if (! in_array($outcome, [self::ERASE, self::BLOCK, self::HELD], true)) {
            throw new InvalidArgumentException("Unknown anonymization outcome: {$outcome}.");
        }

        if ($outcome === self::BLOCK && $retainUntil === null) {
            throw new InvalidArgumentException('A blocked category needs the end of its retention period.');
        }

        if ($basis === '') {
            throw new InvalidArgumentException('A plan entry needs a basis.');
        }
    }
}
