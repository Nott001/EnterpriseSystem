<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Persistence;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Crypt;

/**
 * Eloquent model over iam_users, used by the session guard. Timestamps are set by UserRepository from the
 * Clock (01b: application time, not DB defaults). There is no remember-me token (ADR 023).
 *
 * @property int $id
 * @property string $ulid
 * @property string $username
 * @property string|null $email_enc
 * @property string|null $email_bidx
 * @property string $display_name
 * @property string|null $avatar_key
 * @property string $password_hash
 * @property string $status
 * @property bool $must_change_password
 * @property int $failed_attempts
 * @property \DateTimeImmutable|null $locked_until
 * @property \DateTimeImmutable|null $last_login_at
 * @property string|null $employee_ulid
 * @property string|null $created_by
 * @property int $version
 * @property \DateTimeImmutable $created_at
 * @property \DateTimeImmutable $updated_at
 */
final class UserRecord extends Authenticatable
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    protected $table = 'iam_users';

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = ['id'];

    /** Never serialised, even by accident. */
    protected $hidden = ['password_hash', 'email_enc', 'email_bidx'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'must_change_password' => 'boolean',
            'failed_attempts' => 'integer',
            'version' => 'integer',
            'locked_until' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getRememberTokenName(): string
    {
        return '';
    }

    public function email(): ?string
    {
        return $this->email_enc === null ? null : Crypt::decryptString($this->email_enc);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function etag(): string
    {
        return $this->ulid.':'.$this->version;
    }
}
