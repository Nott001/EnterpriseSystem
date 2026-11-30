<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

/** Who, where and which request an audit row belongs to. */
final readonly class AuditContext
{
    public function __construct(
        public ?string $actorUserUlid = null,
        public ?string $actorRole = null,
        public ?string $ip = null,
        public ?string $userAgent = null,
        public ?string $terminalUlid = null,
        public ?string $traceId = null,
    ) {}
}
