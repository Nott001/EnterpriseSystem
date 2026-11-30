<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Shared\Application\TransactionManager;

/**
 * Security alerts as log records (ADR 022, LOG-05): level `alert`, a stable code, the user ULID and the trace
 * ID, and nothing else. Written after the transaction commits, so a rolled-back change never alerts.
 */
final readonly class SecurityAlerts
{
    public const SUPER_ADMIN_LOGIN = 'SUPER_ADMIN_LOGIN';

    public const ACCOUNT_LOCKED = 'ACCOUNT_LOCKED';

    public const REPEATED_LOCKOUT = 'REPEATED_LOCKOUT';

    public function __construct(private TransactionManager $tx, private Container $container) {}

    public function raise(string $code, string $userUlid): void
    {
        $traceId = $this->traceId();
        $this->tx->afterCommit(static function () use ($code, $userUlid, $traceId): void {
            Log::alert('Security alert '.$code, [
                'security_alert' => $code,
                'user_ulid' => $userUlid,
                'trace_id' => $traceId,
            ]);
        });
    }

    private function traceId(): ?string
    {
        if (! $this->container->bound('request')) {
            return null;
        }
        $request = $this->container->make('request');
        $id = $request instanceof Request ? $request->attributes->get('trace_id') : null;

        return is_string($id) ? $id : null;
    }
}
