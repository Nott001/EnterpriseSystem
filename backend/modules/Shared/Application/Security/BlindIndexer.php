<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Security;

/** Deterministic keyed index for equality search on encrypted columns (CRY-03, 01b §3 BIDX). */
interface BlindIndexer
{
    /** @return string 64 lowercase hex characters. */
    public function index(string $normalisedValue): string;
}
