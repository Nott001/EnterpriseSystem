<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Contracts\TerminalSummary;
use Modules\Sales\Infrastructure\Persistence\ShiftRecord;

/** GET /pos/context and POST /pos/context/terminal (spec 09 §2, ADR 030 item 5). */
final readonly class TerminalContext
{
    public function __construct(private PosSession $session, private CatalogReader $catalog) {}

    /**
     * The user's active terminals, the bound one (selected automatically when there is exactly one), the open shift on
     * it, and the user's own open shift anywhere.
     *
     * @return array{terminals: list<TerminalSummary>, terminal: ?TerminalSummary, shift: ?ShiftRecord, own_shift: ?ShiftRecord, employee_linked: bool}
     */
    public function context(): array
    {
        $user = $this->session->user();
        $terminals = array_values(array_filter($this->catalog->terminalsForUser($user->ulid), fn (TerminalSummary $t) => $t->active));
        $own = ShiftRecord::query()->where('cashier_user_ulid', $user->ulid)->where('status', 'open')->first();

        $bound = $this->session->boundUlid();
        $current = $bound === null ? null : $this->session->usable($bound);
        if ($bound !== null && $current === null) {
            $this->session->unbind();
        }
        if ($current === null && $own !== null) {
            $current = $this->session->usable($own->terminal_ulid);
        } elseif ($current === null && count($terminals) === 1) {
            $current = $terminals[0];
        }
        if ($current !== null && $current->id !== $bound) {
            $this->session->bind($current->id);
        }

        return [
            'terminals' => $terminals,
            'terminal' => $current,
            'shift' => $current === null ? null : ShiftRecord::query()->where('terminal_ulid', $current->id)->where('status', 'open')->first(),
            'own_shift' => $own,
            'employee_linked' => $user->employeeUlid !== null,
        ];
    }

    public function select(string $terminalUlid): void
    {
        if ($this->session->user()->employeeUlid === null) {
            throw SalesErrors::employeeNotLinked();
        }
        $terminal = $this->session->usable($terminalUlid) ?? throw SalesErrors::terminalNotAssigned();
        $own = ShiftRecord::query()->where('cashier_user_ulid', $this->session->user()->ulid)->where('status', 'open')->first();
        if ($own !== null && $own->terminal_ulid !== $terminal->id) {
            throw SalesErrors::switchBlocked($own->terminal_code);
        }
        $this->session->bind($terminal->id);
    }
}
