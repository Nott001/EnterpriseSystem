<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

/** Subjects under an active legal hold, grouped by subject type. */
final readonly class HeldSubjects
{
    /** @param  array<string, list<string>>  $held */
    public function __construct(private array $held = []) {}

    public static function none(): self
    {
        return new self;
    }

    public function has(string $type, string $ulid): bool
    {
        return in_array($ulid, $this->held[$type] ?? [], true);
    }

    /** @return list<string> */
    public function ulids(string $type): array
    {
        return array_values(array_unique($this->held[$type] ?? []));
    }
}
