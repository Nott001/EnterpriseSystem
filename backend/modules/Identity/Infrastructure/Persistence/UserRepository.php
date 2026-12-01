<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Persistence;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Domain\Roles\SuperAdminRules;
use Modules\Identity\Domain\Users\EmailAddress;
use Modules\Shared\Application\Security\BlindIndexer;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;

final readonly class UserRepository
{
    public function __construct(
        private Clock $clock,
        private UlidGenerator $ulids,
        private BlindIndexer $blindIndex,
    ) {}

    public function findByUlid(string $ulid): ?UserRecord
    {
        return UserRecord::query()->where('ulid', $ulid)->first();
    }

    public function findById(int $id): ?UserRecord
    {
        return UserRecord::query()->find($id);
    }

    /** Lowercases and trims what was typed; returns null for anything that cannot be a username. */
    public function findByUsername(string $input): ?UserRecord
    {
        $username = strtolower(trim($input));
        if ($username === '' || strlen($username) > 32) {
            return null;
        }

        return UserRecord::query()->where('username', $username)->first();
    }

    public function findByEmail(string $input): ?UserRecord
    {
        $normal = EmailAddress::normalise($input);
        if ($normal === '') {
            return null;
        }

        return UserRecord::query()->where('email_bidx', $this->blindIndex->index($normal))->first();
    }

    public function usernameTaken(string $username): bool
    {
        return UserRecord::query()->where('username', strtolower(trim($username)))->exists();
    }

    public function emailTaken(string $email, ?int $exceptUserId = null): bool
    {
        return UserRecord::query()
            ->where('email_bidx', $this->blindIndex->index(EmailAddress::normalise($email)))
            ->when($exceptUserId !== null, fn ($q) => $q->where('id', '!=', $exceptUserId))
            ->exists();
    }

    public function create(
        string $username,
        string $displayName,
        ?string $email,
        string $passwordHash,
        string $status = UserRecord::STATUS_ACTIVE,
        bool $mustChangePassword = true,
        ?string $createdBy = null,
        ?string $employeeUlid = null,
    ): UserRecord {
        $now = $this->clock->now();
        $user = new UserRecord([
            'ulid' => (string) $this->ulids->generate(),
            'username' => strtolower(trim($username)),
            'display_name' => trim($displayName),
            'password_hash' => $passwordHash,
            'status' => $status,
            'must_change_password' => $mustChangePassword,
            'failed_attempts' => 0,
            'created_by' => $createdBy,
            'employee_ulid' => $employeeUlid,
            'version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->applyEmail($user, $email);
        $user->save();

        return $user;
    }

    /** True when another account is already linked to this employee. */
    public function employeeLinked(string $employeeUlid, ?int $exceptId = null): bool
    {
        return UserRecord::query()
            ->where('employee_ulid', $employeeUlid)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
    }

    /** Sets email_enc and email_bidx (or clears both). Persist with save(). */
    public function applyEmail(UserRecord $user, ?string $email): void
    {
        $normal = $email === null ? '' : EmailAddress::normalise($email);
        $user->email_enc = $normal === '' ? null : Crypt::encryptString($normal);
        $user->email_bidx = $normal === '' ? null : $this->blindIndex->index($normal);
    }

    /** Persists changes, bumping version (the ETag) and updated_at. */
    public function save(UserRecord $user): void
    {
        $user->version = $user->exists ? $user->version + 1 : 1;
        $user->updated_at = $this->clock->now();
        $user->save();
    }

    /** SELECT … FOR UPDATE; call inside a transaction. */
    public function lockForUpdate(int $id): ?UserRecord
    {
        return UserRecord::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function activeSuperAdminCount(): int
    {
        return DB::table('iam_users as u')
            ->join('iam_user_roles as ur', 'ur.user_id', '=', 'u.id')
            ->join('iam_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('r.code', SuperAdminRules::ROLE)
            ->where('u.status', UserRecord::STATUS_ACTIVE)
            ->count();
    }
}
