<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Auth\SessionKeys;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Shared\Domain\Clock;
use Tests\TestCase;

/**
 * Real users for feature tests (spec 05). Spec 04's HttpTestDoubles::signIn stays for platform tests that
 * only need "some actor with test.sample".
 *
 * @mixin TestCase
 */
trait SignsIn
{
    public const TEST_PASSWORD = 'correct horse battery staple';

    private int $signsInCounter = 0;

    /**
     * @param  list<string>  $roleCodes
     * @param  array{username?: string, display_name?: string, email?: string|null, password?: string, status?: string, must_change_password?: bool}  $attributes
     */
    protected function makeUser(array $roleCodes = ['ADMIN'], array $attributes = []): UserRecord
    {
        $n = ++$this->signsInCounter;
        $user = app(UserRepository::class)->create(
            username: $attributes['username'] ?? "test.user{$n}",
            displayName: $attributes['display_name'] ?? "Test User {$n}",
            email: $attributes['email'] ?? null,
            passwordHash: Hash::make($attributes['password'] ?? self::TEST_PASSWORD),
            status: $attributes['status'] ?? UserRecord::STATUS_ACTIVE,
            mustChangePassword: $attributes['must_change_password'] ?? false,
        );
        app(RoleRepository::class)->setRoles($user->id, $roleCodes, null, null);

        return $user;
    }

    /** Links the account to a synthetic employee ULID, as POS terminal operators must be (ADR 040 item 3). */
    protected function linkToEmployee(UserRecord $user): UserRecord
    {
        if ($user->employee_ulid === null) {
            $user->employee_ulid = (string) Str::ulid();
            $user->save();
        }

        return $user;
    }

    /**
     * A fully signed-in user (stage complete, fresh timestamps).
     *
     * @param  list<string>  $roleCodes
     * @param  array{username?: string, display_name?: string, email?: string|null, password?: string, status?: string, must_change_password?: bool}  $attributes
     */
    protected function signInAs(array $roleCodes = ['ADMIN'], array $attributes = []): UserRecord
    {
        $user = $this->makeUser($roleCodes, $attributes);
        $this->signInExisting($user);

        return $user;
    }

    protected function signInExisting(UserRecord $user, SessionStage $stage = SessionStage::Complete): void
    {
        $now = app(Clock::class)->now()->getTimestamp();
        $this->actingAs($user, 'web');
        $this->withSession([
            SessionKeys::STAGE => $stage->value,
            SessionKeys::STARTED_AT => $now,
            SessionKeys::LAST_ACTIVITY_AT => $now,
        ]);
    }

    /** Puts the session in an earlier sign-in stage. PendingMfa leaves the guard without a user. */
    protected function signInPending(UserRecord $user, SessionStage $stage): void
    {
        if ($stage === SessionStage::PendingMfa) {
            app('auth')->guard('web')->forgetUser();
            $now = app(Clock::class)->now()->getTimestamp();
            $this->withSession([
                SessionKeys::STAGE => $stage->value,
                SessionKeys::PENDING_USER_ID => $user->id,
                SessionKeys::STARTED_AT => $now,
                SessionKeys::LAST_ACTIVITY_AT => $now,
            ]);

            return;
        }
        $this->signInExisting($user, $stage);
    }

    /** Step-up re-authentication done just now (AUTH-07). */
    protected function satisfyReauth(): void
    {
        $this->withSession([SessionKeys::REAUTH_UNTIL => app(Clock::class)->now()->getTimestamp() + 600]);
    }
}
