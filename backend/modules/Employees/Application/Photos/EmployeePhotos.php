<?php

declare(strict_types=1);

namespace Modules\Employees\Application\Photos;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Employees\Application\EmployeeFields;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeRepository;
use Modules\Settings\Contracts\PrivacyNotices;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\Exceptions\PreconditionFailed;
use Modules\Shared\Application\Images\ImageReencoder;
use Modules\Shared\Application\Images\InvalidImage;
use Modules\Shared\Application\Privacy\ConsentRegistry;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * Employee photos (VAL-05, ADR 028 item 9): consent first; the upload is decoded and re-encoded to an 800 px JPEG
 * and a 96 px thumbnail with no metadata. Old objects are deleted only after the commit; a failed save deletes
 * the new ones. Removing the photo withdraws consent.
 */
final readonly class EmployeePhotos
{
    public const MAX_BYTES = 5_242_880;

    public const FULL_SIDE = 800;

    public const THUMB_SIDE = 96;

    public function __construct(
        private ImageReencoder $images,
        private EmployeePhotoStorage $storage,
        private EmployeeRepository $employees,
        private TransactionManager $transactions,
        private AuditLogger $audit,
        private Clock $clock,
        private ConsentRegistry $consents,
        private ActorResolver $actor,
        private PrivacyNotices $notices,
    ) {}

    public function upload(EmployeeRecord $target, string $bytes, bool $consent): void
    {
        if (! $consent) {
            $message = 'Confirm the employee agreed to have a photo on file.';
            throw new DomainRuleViolation('PHOTO_CONSENT_REQUIRED', $message, ['errors' => ['consent' => [$message]]]);
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw self::invalid('The photo must be 5 MB or smaller.');
        }
        try {
            $full = $this->images->toJpeg($bytes, self::FULL_SIDE);
            $thumb = $this->images->toJpeg($bytes, self::THUMB_SIDE);
        } catch (InvalidImage $e) {
            throw self::invalid($e->getMessage());
        }

        $key = $this->storage->put($full, $thumb);
        try {
            $this->transactions->run(function () use ($target, $key): void {
                $employee = $this->lock($target);
                $previous = $employee->photo_key;
                $employee->photo_key = $key;
                $employee->photo_consent_at = $this->clock->now()->format('Y-m-d H:i:s.u');
                $this->save($employee);
                // DATA-02: the photo is the one consent-based field (ADR 037 item 19).
                $this->consents->give($employee->ulid, 'photo', [
                    'method' => 'recorded_by_hr',
                    'recorded_by' => $this->actor->currentUserUlid(),
                    'notice_version' => $this->notices->current()?->version,
                ]);
                $this->audit->record('employee.photo_updated', new AuditSubject(EmployeeFields::SUBJECT, $employee->ulid), ['has_photo' => $previous !== null], ['has_photo' => true]);
                if ($previous !== null) {
                    $this->transactions->afterCommit(fn () => $this->storage->delete($previous));
                }
            });
        } catch (\Throwable $e) {
            $this->storage->delete($key);
            throw $e;
        }
    }

    public function remove(EmployeeRecord $target): void
    {
        $this->transactions->run(function () use ($target): void {
            $this->removeLocked($this->lock($target));
        });
    }

    /** ADR 037 item 19: withdrawing the photo consent deletes the photo. Runs in the caller's transaction. */
    public function removeForWithdrawnConsent(string $employeeUlid): void
    {
        $employee = $this->employees->findByUlid($employeeUlid) ?? throw new NotFound;
        $this->removeLocked($this->lock($employee));
    }

    private function removeLocked(EmployeeRecord $employee): void
    {
        $previous = $employee->photo_key;
        if ($previous === null && $employee->photo_consent_at === null) {
            return;
        }
        $employee->photo_key = null;
        $employee->photo_consent_at = null;
        $this->save($employee);
        $this->audit->record('employee.photo_removed', new AuditSubject(EmployeeFields::SUBJECT, $employee->ulid), ['has_photo' => $previous !== null], ['has_photo' => false]);
        if ($previous !== null) {
            $this->transactions->afterCommit(fn () => $this->storage->delete($previous));
        }
    }

    /** The JPEG bytes, or null when the employee has no photo. */
    public function bytes(EmployeeRecord $employee, bool $thumbnail): ?string
    {
        return $employee->photo_key === null ? null : $this->storage->get($employee->photo_key, $thumbnail);
    }

    private function lock(EmployeeRecord $target): EmployeeRecord
    {
        return $this->employees->lockForUpdate($target->id) ?? throw new NotFound;
    }

    private function save(EmployeeRecord $employee): void
    {
        if (! $this->employees->save($employee)) {
            throw new PreconditionFailed;
        }
    }

    private static function invalid(string $message): DomainRuleViolation
    {
        return new DomainRuleViolation('UPLOAD_INVALID_IMAGE', $message, ['errors' => ['photo' => [$message]]]);
    }
}
