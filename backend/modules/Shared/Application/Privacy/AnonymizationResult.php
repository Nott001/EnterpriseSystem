<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

/** Rows changed by one anonymizer, keyed by category. */
final readonly class AnonymizationResult
{
    /** @param  array<string, int>  $counts */
    public function __construct(public array $counts = []) {}

    public static function empty(): self
    {
        return new self;
    }

    public function total(): int
    {
        return array_sum($this->counts);
    }
}
