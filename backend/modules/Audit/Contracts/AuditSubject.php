<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

/** What an audit row is about, e.g. ('employee', '<employee ulid>'). */
final readonly class AuditSubject
{
    public function __construct(
        public string $type,
        public string $ulid,
    ) {}
}
