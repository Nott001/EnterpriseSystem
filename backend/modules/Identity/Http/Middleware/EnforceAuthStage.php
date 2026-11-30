<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Shared\Application\Exceptions\Forbidden;
use Symfony\Component\HttpFoundation\Response;

/**
 * api.v1 group: a restricted session (ADR 018) may call only its step's endpoints, matched by method and
 * route URI. Public routes (config api.public_routes) stay reachable: they need no sign-in anyway.
 */
final class EnforceAuthStage
{
    /** @var array<string, list<string>> stage => allowed "METHOD uri" */
    public const ALLOWED = [
        'password_change' => [
            'GET api/v1/auth/me',
            'POST api/v1/auth/logout',
            'POST api/v1/auth/reauth',
            'POST api/v1/me/password',
        ],
        'mfa_enrollment' => [
            'GET api/v1/auth/me',
            'POST api/v1/auth/logout',
            'POST api/v1/me/mfa/setup',
            'POST api/v1/me/mfa/confirm',
        ],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $stage = $request->hasSession() ? $request->session()->get(SessionKeys::STAGE) : null;
        if ($stage === SessionStage::PasswordChange->value || $stage === SessionStage::MfaEnrollment->value) {
            $uri = ltrim((string) $request->route()?->uri(), '/');
            $method = $request->method() === 'HEAD' ? 'GET' : $request->method();
            $pair = $method.' '.$uri;
            /** @var list<string> $public */
            $public = config('api.public_routes', []);
            if (! in_array($pair, self::ALLOWED[$stage], true) && ! in_array($pair, $public, true)) {
                throw $stage === SessionStage::PasswordChange->value
                    ? new Forbidden('PASSWORD_CHANGE_REQUIRED', 'Change your password to continue.')
                    : new Forbidden('AUTH_MFA_REQUIRED', 'Set up two-step verification to continue.');
            }
        }

        /** @var Response */
        return $next($request);
    }
}
