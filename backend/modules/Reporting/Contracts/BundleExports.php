<?php

declare(strict_types=1);

namespace Modules\Reporting\Contracts;

/** Requests an AES-256 encrypted ZIP export from a registered BundleSource (ADR 037 item 8). */
interface BundleExports
{
    /**
     * Builds the bundle now (bundles are small, one subject), so the passphrase is never stored or queued.
     *
     * @param  array<string, mixed>  $params
     * @return array{export_id: string, passphrase: string, summary: array<string, mixed>}
     */
    public function request(string $key, array $params, string $reason): array;
}
