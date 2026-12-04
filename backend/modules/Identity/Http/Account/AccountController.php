<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Account;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Modules\Identity\Application\Account\ChangePassword;
use Modules\Identity\Application\Account\MfaEnrollment;
use Modules\Identity\Application\Account\MyProfile;
use Modules\Identity\Application\Account\MySessions;
use Modules\Identity\Application\Account\SecurityActivity;
use Modules\Identity\Http\UserPresenter;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Http\Concerns\HandlesETags;

/** My Account (spec 05 §3, §5): routes under /me, all behind permission:self.profile. */
final class AccountController
{
    use HandlesETags;

    /** GET /me/profile (ADR 043): the signed-in user with the ETag that PATCH /me/profile needs. */
    public function profile(Request $request, UserPresenter $presenter): JsonResponse
    {
        return self::userResponse(self::user($request), $presenter);
    }

    public function updateProfile(UpdateProfileRequest $request, MyProfile $profile, UserPresenter $presenter): JsonResponse
    {
        $user = self::user($request);
        $this->assertIfMatch($request, self::userEtag($user));

        return self::userResponse($profile->rename($user, $user->version, $request->string('display_name')->value()), $presenter);
    }

    public function uploadAvatar(UploadAvatarRequest $request, MyProfile $profile, UserPresenter $presenter): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('image');
        $bytes = (string) file_get_contents($file->getRealPath() ?: throw new NotFound);

        return self::userResponse($profile->replaceAvatar(self::user($request), $bytes), $presenter);
    }

    public function removeAvatar(EmptyRequest $request, MyProfile $profile, UserPresenter $presenter): JsonResponse
    {
        return self::userResponse($profile->removeAvatar(self::user($request)), $presenter);
    }

    /** The picture itself, `size` 96 (default) or 256. Private: never cached by shared caches. */
    public function avatar(Request $request, MyProfile $profile): Response
    {
        $size = (string) $request->query('size', '96');
        if (! in_array($size, ['96', '256'], true)) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', 'size must be 96 or 256.', ['parameter' => 'size']);
        }
        $webp = $profile->avatar(self::user($request)->refresh(), (int) $size);
        if ($webp === null) {
            throw new NotFound('NOT_FOUND', 'You have no profile picture.');
        }

        return new Response($webp, 200, [
            'Content-Type' => 'image/webp',
            'Content-Length' => (string) strlen($webp),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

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

    private static function userEtag(UserRecord $user): string
    {
        return '"'.$user->etag().'"';
    }

    private static function userResponse(UserRecord $user, UserPresenter $presenter): JsonResponse
    {
        $user->refresh();
        $etag = self::userEtag($user);

        return new JsonResponse(['data' => $presenter->present($user), 'meta' => ['etag' => $etag]], 200, ['ETag' => $etag], JSON_UNESCAPED_SLASHES);
    }

    private static function user(Request $request): UserRecord
    {
        $user = $request->user('web');

        return $user instanceof UserRecord ? $user : throw new Unauthenticated;
    }
}
