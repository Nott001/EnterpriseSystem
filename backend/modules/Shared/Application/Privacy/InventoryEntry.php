<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

/** One field of one table: what it is, why it is processed, how long it is kept and who may see it. */
final readonly class InventoryEntry
{
    /** @param  list<string>  $roles */
    public function __construct(
        public string $table,
        public string $field,
        public string $classification,
        public string $purpose,
        public string $lawfulBasis,
        public string $retentionCategory,
        public array $roles,
    ) {}
}
