<?php

declare(strict_types=1);

namespace Modules\Privacy\Domain;

use DateTimeImmutable;
use DateTimeZone;

/** A legal hold blocks disposal and erasure until it is released; the row is never deleted (ADR 036 item 16). */
final readonly class LegalHold
{
    public const SUBJECT_TYPES = ['employee', 'user', 'pay_run', 'sale', 'dsar', 'incident'];

    public function __construct(
        public string $ulid,
        public string $subjectType,
        public string $subjectUlid,
        public string $reason,
        public string $placedBy,
        public DateTimeImmutable $placedAt,
        public ?string $releasedBy = null,
        public ?DateTimeImmutable $releasedAt = null,
    ) {}

    public function active(): bool
    {
        return $this->releasedAt === null;
    }

    public static function utc(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
