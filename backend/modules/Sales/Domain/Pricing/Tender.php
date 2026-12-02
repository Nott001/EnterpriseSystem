<?php

declare(strict_types=1);

namespace Modules\Sales\Domain\Pricing;

/** One payment towards a sale (spec 09 §3.5). Only cash produces change. */
final readonly class Tender
{
    public const CASH = 'CASH';

    public const CARD = 'CARD_EXTERNAL';

    public const EWALLET = 'EWALLET_EXTERNAL';

    public const METHODS = [self::CASH, self::CARD, self::EWALLET];

    public function __construct(public string $method, public int $amountCentavos) {}
}
