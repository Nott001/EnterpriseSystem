<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Account;

/** Private object storage for profile pictures (ADR 043, VAL-05). */
interface AvatarStorage
{
    /**
     * Stores the renditions under one new random key and returns it.
     *
     * @param  array<int, string>  $renditions  size in px => WebP bytes
     */
    public function put(array $renditions): string;

    public function get(string $key, int $size): ?string;

    /** @param list<int> $sizes */
    public function delete(string $key, array $sizes): void;
}
