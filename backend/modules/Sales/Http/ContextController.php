<?php

declare(strict_types=1);

namespace Modules\Sales\Http;

use Illuminate\Http\JsonResponse;
use Modules\Catalog\Contracts\TerminalSummary;
use Modules\Sales\Application\TerminalContext;
use Modules\Sales\Http\Requests\SelectTerminalRequest;

/** The cashier's terminal context (spec 09 §2, ADR 030 item 5). */
final class ContextController
{
    use Responds;

    public function __construct(private readonly TerminalContext $context, private readonly SalesPresenter $presenter) {}

    public function show(): JsonResponse
    {
        $c = $this->context->context();

        return self::one([
            'terminals' => array_map(fn (TerminalSummary $t) => $this->presenter->terminal($t), $c['terminals']),
            'terminal' => $c['terminal'] === null ? null : $this->presenter->terminal($c['terminal']),
            'shift' => $c['shift'] === null ? null : $this->presenter->shift($c['shift'], true),
            'own_shift' => $c['own_shift'] === null ? null : ['id' => $c['own_shift']->ulid, 'terminal_code' => $c['own_shift']->terminal_code],
            'employee_linked' => $c['employee_linked'],
        ]);
    }

    public function select(SelectTerminalRequest $request): JsonResponse
    {
        $this->context->select((string) $request->validated('terminal_id'));

        return $this->show();
    }
}
