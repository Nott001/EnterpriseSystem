<?php

declare(strict_types=1);

namespace Modules\Settings\Contracts;

/** A published privacy notice version (DATA-02). bodyMd is the Markdown source as published. */
final readonly class PrivacyNotice
{
    public function __construct(
        public int $version,
        public string $bodyMd,
        public \DateTimeImmutable $publishedAt,
    ) {}
}
