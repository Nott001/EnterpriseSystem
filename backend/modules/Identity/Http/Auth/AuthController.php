<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Auth;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Identity\Application\Auth\LoginService;
use Modules\Identity\Application\Auth\LogoutService;
use Modules\Identity\Application\Auth\MfaLoginService;
use Modules\Identity\Application\Auth\PasswordResetService;
use Modules\Identity\Application\Auth\ReauthService;
use Modules\Identity\Application\Auth\SessionTimeouts;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\Http\Auth\Requests\ForgotPasswordRequest;
use Modules\Identity\Http\Auth\Requests\LoginRequest;
use Modules\Identity\Http\Auth\Requests\MfaVerifyRequest;
use Modules\Identity\Http\Auth\Requests\ReauthRequest;
use Modules\Identity\Http\Auth\Requests\ResetPasswordRequest;
use Modules\Identity\Http\UserPresenter;
use Modules\Identity\Infrastructure\Auth\SessionCurrentUser;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Persistence\TrustedDeviceRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Domain\Clock;

/** /api/v1/auth/* (spec 05 §5, plan Task 3 contract). */
final class AuthController
{
    /** The trusted-device cookie ("remember this device", ADR 040 item 2). */
    public const DEVICE_COOKIE = '__Host-trusted_device';

    /** Sets the XSRF-TOKEN cookie (the CSRF middleware adds it to every response) and starts a session. */
    public function csrf(): Response
    {
        return response()->noContent();
    }

    public function login(LoginRequest $request, LoginService $service): JsonResponse
    {
        $device = $request->cookie(self::DEVICE_COOKIE);
        $status = $service->attempt($request->session(), $request->string('username')->toString(), $request->string('password')->toString(), $request->ip(), is_string($device) ? $device : null);

        return new JsonResponse(['data' => ['status' => $status->value]]);
    }

    public function verifyMfa(MfaVerifyRequest $request, MfaLoginService $service): JsonResponse
    {
        $result = $service->verifyCode($request->session(), $request->string('code')->toString(), $request->ip(), $request->boolean('remember_device'));
        $response = new JsonResponse(['data' => ['status' => $result->status->value]]);
        if ($result->deviceToken !== null) {
            // HttpOnly, Secure, SameSite=Strict, host-only; encrypted by the cookie middleware (ADR 040 item 2).
            $response->headers->setCookie(cookie(self::DEVICE_COOKIE, $result->deviceToken, TrustedDeviceRepository::DAYS * 24 * 60, '/', null, true, true, false, 'strict'));
        }

        return $response;
    }

    public function logout(Request $request, LogoutService $service): Response
    {
        $service->logout($request->session());

        return response()->noContent();
    }

    public function me(Request $request, CurrentUser $current, UserPresenter $presenter, SessionTimeouts $timeouts, Clock $clock, SettingsReader $settings): JsonResponse
    {
        $user = auth('web')->user();
        $identity = $current->identity();
        if (! $user instanceof UserRecord || $identity === null) {
            throw new AuthenticationException;
        }
        // "View as" (ADR 040 item 6): the page shows the viewed user; the banner names the admin behind it.
        // (CurrentUser is SessionCurrentUser; asking for both would make Laravel skip the second argument.)
        $viewAs = $current instanceof SessionCurrentUser ? $current->viewAs() : null;
        $shown = $viewAs['user'] ?? $user;
        $session = $request->session();
        $last = $session->get(SessionKeys::LAST_ACTIVITY_AT);
        $started = $session->get(SessionKeys::STARTED_AT);
        $reauth = $session->get(SessionKeys::REAUTH_UNTIL);
        $now = $clock->now()->getTimestamp();

        return new JsonResponse(['data' => [
            'user' => $presenter->present($shown),
            'permissions' => $identity->permissions,
            'viewing_as' => $viewAs === null ? null : [
                'admin' => ['id' => $user->ulid, 'display_name' => $user->display_name],
                'expires_at' => self::iso($viewAs['until']),
            ],
            'session' => [
                'stage' => $session->get(SessionKeys::STAGE),
                'idle_expires_at' => self::iso((is_int($last) ? $last : $now) + $timeouts->idleSeconds($user->id)),
                'absolute_expires_at' => self::iso((is_int($started) ? $started : $now) + $timeouts->absoluteSeconds()),
                'reauth_until' => is_int($reauth) && $reauth > $now ? self::iso($reauth) : null,
            ],
            // The bound POS terminal's ULID (spec 09); its name and code come from GET /pos/context.
            'terminal' => $identity->terminalUlid === null ? null : ['id' => $identity->terminalUlid],
            // ADR 026 item 11: the frontend formats dates and money with these, and shows the environment badge.
            'regional' => [
                'timezone' => $settings->get('regional', 'timezone'),
                'date_format' => $settings->get('regional', 'date_format'),
                'currency_display' => $settings->get('regional', 'currency_display'),
            ],
            'environment' => strtoupper((string) config('app.env')),
        ]], 200, [], JSON_UNESCAPED_SLASHES);
    }

    public function reauth(ReauthRequest $request, ReauthService $service): JsonResponse
    {
        $password = $request->input('password');
        $code = $request->input('code');
        $until = $service->confirm($request->session(), is_string($password) ? $password : null, is_string($code) ? $code : null);

        return new JsonResponse(['data' => ['reauth_until' => self::iso($until)]]);
    }

    public function forgotPassword(ForgotPasswordRequest $request, PasswordResetService $service): Response
    {
        $service->requestReset($request->string('email')->toString());

        return response()->noContent(202);
    }

    public function resetPassword(ResetPasswordRequest $request, PasswordResetService $service): Response
    {
        $service->reset($request->session(), $request->string('token')->toString(), $request->string('password')->toString());

        return response()->noContent();
    }

    private static function iso(int $unix): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $unix);
    }
}
