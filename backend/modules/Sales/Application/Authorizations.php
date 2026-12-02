<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Modules\Audit\Contracts\AuditOutcome;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Identity\Contracts\SupervisorCredentials;
use Modules\Sales\Infrastructure\Persistence\AuthorizationRecord;
use Modules\Sales\Infrastructure\Persistence\SaleRecord;
use Modules\Sales\Infrastructure\Persistence\ShiftRecord;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Supervisor authorizations at a terminal (spec 09 §5, AC-05, ADR 030 items 3, 4 and 6). A supervisor signs in
 * at the cashier's terminal; the result is a single-use ID valid for 2 minutes, bound to the action, the sale or
 * shift, and the terminal. The supervisor needs pos.authorize, an assignment to the terminal, and must not be the
 * sale's or shift's cashier.
 */
final readonly class Authorizations
{
    public const VALID_SECONDS = 120;

    public const SALE_ACTIONS = ['void', 'refund'];

    public const SHIFT_ACTIONS = ['variance'];

    public function __construct(
        private PosSession $session,
        private SupervisorCredentials $credentials,
        private CatalogReader $catalog,
        private TransactionManager $transactions,
        private SalesAudit $audit,
        private UlidGenerator $ulids,
        private Clock $clock,
    ) {}

    public function issue(string $username, #[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $code, string $action, ?string $saleUlid, ?string $shiftUlid, ?string $ip): AuthorizationRecord
    {
        $terminal = $this->session->terminal();
        [$sale, $shift] = $this->target($terminal->id, $action, $saleUlid, $shiftUlid);
        $subjectType = $sale !== null ? SalesAudit::SALE : SalesAudit::SHIFT;
        $subjectUlid = $sale !== null ? $sale->ulid : (string) $shift?->ulid;

        $supervisor = $this->credentials->verify($username, $password, $code, $ip) ?? throw SalesErrors::authorizationInvalid('Check the supervisor\'s username, password and code.');
        if (! $supervisor->can('pos.authorize') || ! $this->catalog->isAssigned($terminal->id, $supervisor->ulid)) {
            $this->audit->record('pos.authorization.denied', $subjectType, $subjectUlid, [], ['action' => $action, 'supervisor' => $supervisor->ulid], outcome: AuditOutcome::Denied);

            throw SalesErrors::authorizationInvalid('This user can\'t authorize at this terminal.');
        }
        $cashier = $sale !== null ? $sale->cashier_user_ulid : (string) $shift?->cashier_user_ulid;
        if ($supervisor->ulid === $cashier) {
            $this->audit->record('pos.authorization.denied', $subjectType, $subjectUlid, [], ['action' => $action, 'supervisor' => $supervisor->ulid], 'self-authorization', AuditOutcome::Denied);

            throw SalesErrors::authorizationSelf();
        }

        return $this->transactions->run(function () use ($supervisor, $action, $sale, $shift, $terminal, $subjectType, $subjectUlid): AuthorizationRecord {
            $now = $this->clock->now();
            $record = new AuthorizationRecord;
            $record->ulid = $this->ulids->generate()->value;
            $record->supervisor_user_ulid = $supervisor->ulid;
            $record->action = $action;
            $record->sale_id = $sale?->id;
            $record->shift_id = $shift?->id;
            $record->terminal_ulid = $terminal->id;
            $record->expires_at = $now->modify('+'.self::VALID_SECONDS.' seconds')->format('Y-m-d H:i:s.u');
            $record->created_at = $now->format('Y-m-d H:i:s.u');
            $record->save();
            $this->audit->record('pos.authorization.issued', $subjectType, $subjectUlid, [], ['action' => $action, 'supervisor' => $supervisor->ulid, 'authorization' => $record->ulid]);

            return $record;
        });
    }

    /**
     * Uses an authorization inside the caller's transaction. Returns the supervisor's ULID.
     *
     * @param  'sale'|'shift'  $targetType
     */
    public function consume(?string $authorizationUlid, string $action, string $targetType, int $targetId, string $terminalUlid): string
    {
        if ($authorizationUlid === null || $authorizationUlid === '') {
            throw SalesErrors::authorizationInvalid('This needs a supervisor authorization.');
        }
        $record = AuthorizationRecord::query()->where('ulid', $authorizationUlid)->lockForUpdate()->first();
        $now = $this->clock->now()->format('Y-m-d H:i:s.u');
        $target = $targetType === 'sale' ? $record?->sale_id : $record?->shift_id;
        if ($record === null || $record->action !== $action || $target !== $targetId || $record->terminal_ulid !== $terminalUlid
            || $record->used_at !== null || $record->expires_at <= $now) {
            throw SalesErrors::authorizationInvalid();
        }
        $record->used_at = $now;
        $record->save();

        return $record->supervisor_user_ulid;
    }

    /** @return array{0: ?SaleRecord, 1: ?ShiftRecord} */
    private function target(string $terminalUlid, string $action, ?string $saleUlid, ?string $shiftUlid): array
    {
        if (in_array($action, self::SALE_ACTIONS, true)) {
            $sale = $saleUlid === null ? null : SaleRecord::query()->where('ulid', $saleUlid)->where('terminal_ulid', $terminalUlid)->first();

            return [$sale ?? throw SalesErrors::saleNotFound(), null];
        }
        $shift = $shiftUlid === null ? null : ShiftRecord::query()->where('ulid', $shiftUlid)->where('terminal_ulid', $terminalUlid)->first();

        return [null, $shift ?? throw SalesErrors::shiftNotFound()];
    }
}
