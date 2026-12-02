<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/** A profile as one published version froze it (spec 08 §4): what selling and receipts need. */
final readonly class PublishedProfile
{
    /** @param list<string> $paymentMethods */
    public function __construct(
        public string $id,
        public string $name,
        public int $version,
        public string $taxMode,
        public int $vatPpm,
        public array $paymentMethods,
        public ?string $receiptHeader,
        public ?string $receiptFooter,
    ) {}
}
