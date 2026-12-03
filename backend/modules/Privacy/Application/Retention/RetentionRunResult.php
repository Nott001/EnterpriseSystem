<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Retention;

/** The outcome of one retention run (real or dry), with the counts written to the disposal log. */
final readonly class RetentionRunResult
{
    /**
     * @param  list<array{category: string, rule_version: int, action: string, count: int}>  $categories
     * @param  list<array{category: string, error: string}>  $failures
     */
    public function __construct(
        public string $runUlid,
        public array $categories,
        public array $failures,
    ) {}

    public function failed(): bool
    {
        return $this->failures !== [];
    }

    /** @return array{run_id: string, categories: list<array{category: string, rule_version: int, action: string, count: int}>} */
    public function toArray(): array
    {
        return ['run_id' => $this->runUlid, 'categories' => $this->categories];
    }
}
