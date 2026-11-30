<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

/** Object storage for the company logo (S3; MinIO locally). Implemented in Infrastructure. */
interface CompanyLogoStorage
{
    /** Stores the PNG under a new random key and returns the key. */
    public function put(string $png): string;

    /** The stored bytes, or null when the object is missing. */
    public function get(string $key): ?string;

    public function delete(string $key): void;
}
