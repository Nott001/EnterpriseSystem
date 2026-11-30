<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

/**
 * What an audit row is about, e.g. ('employee', '<employee ulid>'). The ULID is null for a subject that has no
 * identity of its own, e.g. a settings group ('settings.company', null; spec 06).
 */
final readonly class AuditSubject
{
    public function __construct(
        public string $type,
        public ?string $ulid = null,
    ) {}
}
