<?php

declare(strict_types=1);

namespace Modules\Privacy\Contracts;

/** Who acknowledged which privacy notice version (prv_acknowledgments, DATA-02). */
interface NoticeAcknowledgments
{
    public function hasAcknowledged(string $userUlid, int $version): bool;

    /** Idempotent: acknowledging the same version twice keeps the first record. */
    public function record(string $userUlid, int $version, ?string $ip): void;
}
