<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

/** The per-category outcome of an erasure request, before anything is changed. */
final readonly class AnonymizationPlan
{
    /** @param  list<AnonymizationPlanEntry>  $entries */
    public function __construct(public array $entries) {}

    public function held(): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry->outcome === AnonymizationPlanEntry::HELD) {
                return true;
            }
        }

        return false;
    }

    public function eraseCount(): int
    {
        return count(array_filter($this->entries, static fn (AnonymizationPlanEntry $e): bool => $e->outcome === AnonymizationPlanEntry::ERASE));
    }
}
