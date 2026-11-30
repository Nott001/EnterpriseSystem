<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Account;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Identity\Application\Account\ChangePassword;
use Modules\Identity\Application\Account\MfaEnrollment;
use Modules\Identity\Application\Account\MySessions;
use Modules\Identity\Application\Account\SecurityActivity;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Shared\Application\Exceptions\Unauthenticated;

/** My Account (spec 05 §3, §5): routes under /me, all behind permission:self.profile. */
final class AccountController
{
    public function changePassword(ChangePasswordRequest $request, ChangePassword $change): Response
    {
        $change->handle(self::user($request), $request->string('current_password')->value(), $request->string('password')->value(), $request->session());

        return response()->noContent();
    }

    public function setupMfa(EmptyRequest $request, MfaEnrollment $mfa): JsonResponse
    {
        return new JsonResponse(['data' => $mfa->setup(self::user($request))], 200, ['Cache-Control' => 'no-store']);
    }

    public function confirmMfa(ConfirmMfaRequest $request, MfaEnrollment $mfa): JsonResponse
    {
        $codes = $mfa->confirm(self::user($request), $request->string('code')->value());

        return new JsonResponse(['data' => ['recovery_codes' => $codes]], 200, ['Cache-Control' => 'no-store']);
    }

    public function disableMfa(EmptyRequest $request, MfaEnrollment $mfa): Response
    {
        $mfa->disable(self::user($request));

        return response()->noContent();
    }

    public function regenerateRecoveryCodes(EmptyRequest $request, MfaEnrollment $mfa): JsonResponse
    {
        $codes = $mfa->regenerateRecoveryCodes(self::user($request));

        return new JsonResponse(['data' => ['recovery_codes' => $codes]], 200, ['Cache-Control' => 'no-store']);
    }

    public function sessions(Request $request, MySessions $sessions): JsonResponse
    {
        return new JsonResponse(['data' => $sessions->list(self::user($request), $request->session()->getId())]);
    }

    public function revokeSession(EmptyRequest $request, MySessions $sessions, string $id): Response
    {
        $sessions->revoke(self::user($request), $id, $request->session()->getId());

        return response()->noContent();
    }

    public function securityActivity(Request $request, SecurityActivity $activity): JsonResponse
    {
        return new JsonResponse(['data' => $activity->recent(self::user($request)->ulid)]);
    }

    private static function user(Request $request): UserRecord
    {
        $user = $request->user('web');

        return $user instanceof UserRecord ? $user : throw new Unauthenticated;
    }
}
