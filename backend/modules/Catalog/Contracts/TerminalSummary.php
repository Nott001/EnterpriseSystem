<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

final readonly class TerminalSummary
{
    /** @param list<array{id: string, name: string, is_default: bool}> $profiles */
    public function __construct(
        public string $id,
        public string $code,
        public string $name,
        public ?string $location,
        public bool $active,
        public array $profiles,
    ) {}
}
