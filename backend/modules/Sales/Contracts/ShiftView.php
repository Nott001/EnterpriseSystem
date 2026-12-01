<?php

declare(strict_types=1);

namespace Modules\Sales\Contracts;

/** A shift for reports, with its readings (X and Z) as stored. Times are ISO 8601 UTC. */
final readonly class ShiftView
{
    /** @param list<array{id: string, type: string, generated_at: string, generated_by: string, data: array<string, mixed>}> $readings */
    public function __construct(
        public string $id,
        public string $terminalUlid,
        public string $terminalCode,
        public string $cashierUserUlid,
        public string $status,
        public string $openedAt,
        public int $openingFloatCentavos,
        public ?string $closedAt,
        public ?int $expectedCashCentavos,
        public ?int $countedCashCentavos,
        public ?int $varianceCentavos,
        public array $readings,
    ) {}
}
