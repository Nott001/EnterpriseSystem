<?php

declare(strict_types=1);

namespace Modules\Reporting\Contracts;

/**
 * A multi-file export (ADR 037 item 8), implemented by the owning module and tagged `reporting.bundle_sources`.
 * The pipeline zips the files, encrypts them, stores, expires and audits the download like every export.
 */
interface BundleSource
{
    public function key(): string;

    /** @return list<string> Holding any one lets a user request and download the bundle. */
    public function permissions(): array;

    /**
     * @param  array<string, mixed>  $params
     * @return array{files: array<string, string>, summary: array<string, mixed>} file name => contents, and a
     *                                                                            PI-free summary for the audit
     */
    public function build(array $params): array;
}
