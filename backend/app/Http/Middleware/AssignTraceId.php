<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Shared\Domain\UlidGenerator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request a fresh ULID trace ID (never taken from the client): request attribute `trace_id`,
 * shared log context, and the `X-Trace-Id` response header. Safe to run twice (global and api.v1 group).
 */
final class AssignTraceId
{
    public const ATTRIBUTE = 'trace_id';

    public function __construct(private readonly UlidGenerator $ulids) {}

    public function handle(Request $request, Closure $next): Response
    {
        $traceId = $request->attributes->get(self::ATTRIBUTE);
        if (! is_string($traceId) || $traceId === '') {
            $traceId = $this->ulids->generate()->value;
            $request->attributes->set(self::ATTRIBUTE, $traceId);
            Log::shareContext([self::ATTRIBUTE => $traceId]);
        }

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set('X-Trace-Id', $traceId);

        return $response;
    }
}
