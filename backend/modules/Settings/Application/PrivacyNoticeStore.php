<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

use Modules\Settings\Contracts\PrivacyNotice;

/** Write side of sys_privacy_notices (implemented in Infrastructure). */
interface PrivacyNoticeStore
{
    /** The highest published version, or 0. */
    public function latestVersion(): int;

    /** Inserts a version; false when that version number was taken by a concurrent publish. */
    public function insert(int $version, string $bodyMd, \DateTimeImmutable $publishedAt, string $publishedBy): bool;

    public function find(int $version): ?PrivacyNotice;
}
