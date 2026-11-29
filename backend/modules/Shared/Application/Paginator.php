<?php

declare(strict_types=1);

namespace Modules\Shared\Application;

/** One page of a list result plus the numbers for the `meta.page` block (02 §3). */
final readonly class Paginator
{
    /**
     * @param  array<int, mixed>  $items
     */
    public function __construct(
        public array $items,
        public int $number,
        public int $size,
        public int $total,
    ) {
        if ($number < 1 || $size < 1 || $total < 0) {
            throw new \InvalidArgumentException('Page number and size must be at least 1 and total cannot be negative.');
        }
    }

    public function totalPages(): int
    {
        return $this->total === 0 ? 0 : intdiv($this->total - 1, $this->size) + 1;
    }

    /**
     * @return array{page: array{number: int, size: int, total: int, total_pages: int}}
     */
    public function meta(): array
    {
        return ['page' => [
            'number' => $this->number,
            'size' => $this->size,
            'total' => $this->total,
            'total_pages' => $this->totalPages(),
        ]];
    }
}
