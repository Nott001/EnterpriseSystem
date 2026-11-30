<?php

declare(strict_types=1);

namespace Modules\Privacy\Tests\Support;

use Modules\Settings\Contracts\PrivacyNotice;
use Modules\Settings\Contracts\PrivacyNotices;

/** Stands in for Settings' notice store in Privacy, Audit and Reporting tests. Null means nothing is published. */
final class FakePrivacyNotices implements PrivacyNotices
{
    public int $reads = 0;

    public function __construct(public ?PrivacyNotice $current = null) {}

    public static function bind(?int $version = null): self
    {
        $fake = new self;
        if ($version !== null) {
            $fake->publish($version);
        }
        app()->instance(PrivacyNotices::class, $fake);

        return $fake;
    }

    public function publish(int $version): void
    {
        $this->current = new PrivacyNotice($version, "# Privacy notice v{$version}\n\nSynthetic text.", new \DateTimeImmutable('2026-11-30T00:00:00Z'));
    }

    public function current(): ?PrivacyNotice
    {
        $this->reads++;

        return $this->current;
    }
}
