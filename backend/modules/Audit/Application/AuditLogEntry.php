<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Modules\Audit\Contracts\ActorDirectory;

/** One aud_logs row as the viewer shows it. `changes` is as stored: already redacted when it was written. */
final readonly class AuditLogEntry
{
    /**
     * @param  list<string>  $actorRoles
     * @param  array<string, mixed>|null  $changes
     */
    public function __construct(
        public string $ulid,
        public \DateTimeImmutable $occurredAt,
        public ?string $actorUlid,
        public array $actorRoles,
        public string $action,
        public ?string $subjectType,
        public ?string $subjectUlid,
        public string $outcome,
        public ?string $ip,
        public ?string $userAgent,
        public ?string $terminalUlid,
        public ?string $traceId,
        public ?string $reason,
        public ?array $changes,
        public string $prevHash,
        public string $hash,
        public ?string $actorName = null,
    ) {}

    /** The action prefix before the first dot, e.g. "auth" for "auth.login". */
    public function module(): string
    {
        return explode('.', $this->action, 2)[0];
    }

    /** @param  array<string, string>  $names  ulid => display name */
    public function named(array $names): self
    {
        if ($this->actorUlid === null || ! isset($names[$this->actorUlid])) {
            return $this;
        }

        return new self(
            $this->ulid, $this->occurredAt, $this->actorUlid, $this->actorRoles, $this->action, $this->subjectType,
            $this->subjectUlid, $this->outcome, $this->ip, $this->userAgent, $this->terminalUlid, $this->traceId,
            $this->reason, $this->changes, $this->prevHash, $this->hash, $names[$this->actorUlid],
        );
    }

    /**
     * @param  list<self>  $entries
     * @return list<self>
     */
    public static function nameAll(array $entries, ActorDirectory $actors): array
    {
        $ulids = array_values(array_unique(array_filter(array_map(fn (self $e): ?string => $e->actorUlid, $entries))));
        $names = $ulids === [] ? [] : $actors->displayNames($ulids);

        return array_map(fn (self $e): self => $e->named($names), $entries);
    }
}
