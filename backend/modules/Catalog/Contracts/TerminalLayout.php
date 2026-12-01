<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/**
 * A terminal's published layouts. Profiles never published, or archived, are left out (ADR 029 item 13).
 * The ETag changes only when a profile is published or the assignments or active flag change.
 */
final readonly class TerminalLayout
{
    /** @param list<array{id: string, slug: string, name: string, version: int, is_default: bool, snapshot: array<string, mixed>}> $profiles */
    public function __construct(
        public TerminalSummary $terminal,
        public array $profiles,
        public string $etag,
    ) {}
}
