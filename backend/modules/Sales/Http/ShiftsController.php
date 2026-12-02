<?php

declare(strict_types=1);

namespace Modules\Sales\Http;

use Illuminate\Http\JsonResponse;
use Modules\Sales\Application\Shifts;
use Modules\Sales\Http\Requests\CashMovementRequest;
use Modules\Sales\Http\Requests\CloseShiftRequest;
use Modules\Sales\Http\Requests\OpenShiftRequest;

/** Shifts, cash movements and readings (spec 09 §4). Every shift is looked up on the session terminal. */
final class ShiftsController
{
    use Responds;

    public function __construct(private readonly Shifts $shifts, private readonly SalesPresenter $presenter) {}

    public function store(OpenShiftRequest $request): JsonResponse
    {
        $shift = $this->shifts->open((int) $request->validated('opening_float_centavos'));

        return self::one($this->presenter->shift($shift, true), 201, '/api/v1/pos/shifts/current');
    }

    public function current(): JsonResponse
    {
        $shift = $this->shifts->current();

        return self::one($shift === null ? null : $this->presenter->shift($shift, true));
    }

    public function cashMovement(CashMovementRequest $request, string $shift): JsonResponse
    {
        /** @var array{type: string, amount_centavos: int, reason: string} $input */
        $input = $request->validated();
        $record = $this->shifts->recordMovement($shift, $input['type'], $input['amount_centavos'], $input['reason']);

        return self::one($this->presenter->shift($record, true), 201);
    }

    public function xReading(string $shift): JsonResponse
    {
        return self::one($this->presenter->reading($this->shifts->xReading($shift)), 201);
    }

    public function close(CloseShiftRequest $request, string $shift): JsonResponse
    {
        /** @var list<array{denomination_centavos: int, count: int}> $rows */
        $rows = $request->validated('counts');
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['denomination_centavos']] = $row['count'];
        }
        $result = $this->shifts->close($shift, $counts, $request->validated('note'), $request->validated('authorization_id'));

        return self::one(['shift' => $this->presenter->shift($result['shift']), 'reading' => $this->presenter->reading($result['reading'])]);
    }
}
