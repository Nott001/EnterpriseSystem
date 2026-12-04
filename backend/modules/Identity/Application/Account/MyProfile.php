<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Account;

use Modules\Identity\Application\Users\UserChangeRecorder;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\Images\ImageReencoder;
use Modules\Shared\Application\Images\InvalidImage;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * What account holders change about themselves (ADR 043): their display name and profile picture. Username and
 * email stay with administrators. The picture is decoded and re-encoded to WebP (96 and 256 px), so metadata and
 * anything appended is dropped and the original is not kept (VAL-05). Old objects are deleted only after the
 * commit; a failed save deletes the new ones.
 */
final readonly class MyProfile
{
    public const MAX_BYTES = 5_242_880;

    public const SIZES = [96, 256];

    public function __construct(
        private UserRepository $users,
        private TransactionManager $transactions,
        private UserChangeRecorder $recorder,
        private ImageReencoder $images,
        private AvatarStorage $storage,
    ) {}

    public function rename(UserRecord $user, int $expectedVersion, string $displayName): UserRecord
    {
        $name = trim($displayName);

        return $this->transactions->run(function () use ($user, $expectedVersion, $name): UserRecord {
            $row = $this->lock($user);
            if ($row->version !== $expectedVersion) {
                throw new PreconditionFailed;
            }
            if ($row->display_name === $name) {
                return $row;
            }
            // Display name is classified PI, so the audit trail shows only that it changed.
            $before = $row->display_name;
            $row->display_name = $name;
            $this->users->save($row);
            $this->recorder->audit('user.profile_updated', $row, ['display_name' => $before], ['display_name' => $name]);

            return $row;
        });
    }

    public function replaceAvatar(UserRecord $user, string $bytes): UserRecord
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw self::invalid('The picture must be 5 MB or smaller.');
        }
        $renditions = [];
        try {
            foreach (self::SIZES as $size) {
                $renditions[$size] = $this->images->toWebp($bytes, $size);
            }
        } catch (InvalidImage $e) {
            throw self::invalid($e->getMessage());
        }

        $key = $this->storage->put($renditions);
        try {
            return $this->transactions->run(function () use ($user, $key): UserRecord {
                $row = $this->lock($user);
                $previous = $row->avatar_key;
                $row->avatar_key = $key;
                $this->users->save($row);
                $this->recorder->audit('user.avatar_changed', $row, ['has_avatar' => $previous !== null], ['has_avatar' => true]);
                if ($previous !== null) {
                    $this->transactions->afterCommit(fn () => $this->storage->delete($previous, self::SIZES));
                }

                return $row;
            });
        } catch (\Throwable $e) {
            $this->storage->delete($key, self::SIZES);
            throw $e;
        }
    }

    public function removeAvatar(UserRecord $user): UserRecord
    {
        return $this->transactions->run(function () use ($user): UserRecord {
            $row = $this->lock($user);
            $previous = $row->avatar_key;
            if ($previous === null) {
                return $row;
            }
            $row->avatar_key = null;
            $this->users->save($row);
            $this->recorder->audit('user.avatar_removed', $row, ['has_avatar' => true], ['has_avatar' => false]);
            $this->transactions->afterCommit(fn () => $this->storage->delete($previous, self::SIZES));

            return $row;
        });
    }

    public function avatar(UserRecord $user, int $size): ?string
    {
        return $user->avatar_key === null ? null : $this->storage->get($user->avatar_key, $size);
    }

    private function lock(UserRecord $user): UserRecord
    {
        return $this->users->lockForUpdate($user->id) ?? throw new \LogicException('User row vanished.');
    }

    private static function invalid(string $message): DomainRuleViolation
    {
        return new DomainRuleViolation('UPLOAD_INVALID_IMAGE', $message, ['errors' => ['image' => [$message]]]);
    }
}
