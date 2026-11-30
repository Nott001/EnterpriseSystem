<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/** Extra data another module shows on the user details page (e.g. POS PIN status in spec 08). */
interface UserAccountExtension
{
    /** Stable key, e.g. "pos". */
    public function key(): string;

    public function title(): string;

    /** Permission the viewer needs to see this extension. */
    public function permission(): string;

    /** @return array<string, mixed> Display-safe values only. */
    public function data(string $userUlid): array;
}
