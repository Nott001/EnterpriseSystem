<?php

declare(strict_types=1);

namespace Modules\Sales\Domain\Pricing;

final readonly class Cart
{
    public const TAX_NONE = 'none';

    public const TAX_VAT_INCLUSIVE = 'vat_inclusive';

    /**
     * @param  list<CartLine>  $lines
     * @param  list<Tender>|null  $payments  Null when only quoting.
     */
    public function __construct(
        public string $taxMode,
        public int $vatPpm,
        public array $lines,
        public ?array $payments = null,
    ) {}
}
