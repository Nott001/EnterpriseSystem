<?php

declare(strict_types=1);

namespace Modules\Audit\Infrastructure;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Modules\Audit\Application\AuditContext;
use Modules\Audit\Application\AuditContextProvider;
use Modules\Shared\Application\ActorResolver;

/**
 * Reads the current HTTP request (trace_id attribute set by the trace middleware, client IP,
 * user agent) and the ActorResolver. Console commands have no client, so IP, user agent and trace
 * stay empty there.
 */
final class RequestAuditContextProvider implements AuditContextProvider
{
    private const MAX_USER_AGENT = 255;

    private const MAX_ROLE = 64;

    private const TRACE_ID_PATTERN = '/^[0-9A-Za-z_-]{1,26}$/';

    public function __construct(private readonly Application $app) {}

    public function context(): AuditContext
    {
        $actors = $this->app->make(ActorResolver::class);
        $roles = implode(',', $actors->currentRoles());

        $request = $this->httpRequest();
        $userAgent = $request?->userAgent();
        $traceId = $request?->attributes->get('trace_id');

        return new AuditContext(
            actorUserUlid: $actors->currentUserUlid(),
            actorRole: $roles === '' ? null : substr($roles, 0, self::MAX_ROLE),
            ip: $request?->ip(),
            userAgent: $userAgent === null || $userAgent === ''
                ? null
                : mb_substr(mb_scrub($userAgent, 'UTF-8'), 0, self::MAX_USER_AGENT),
            terminalUlid: null,
            traceId: is_string($traceId) && preg_match(self::TRACE_ID_PATTERN, $traceId) === 1 ? $traceId : null,
        );
    }

    private function httpRequest(): ?Request
    {
        // Under the console kernel the bound request is a placeholder built from argv, not a client.
        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            return null;
        }

        $request = $this->app->make('request');

        return $request instanceof Request ? $request : null;
    }
}
