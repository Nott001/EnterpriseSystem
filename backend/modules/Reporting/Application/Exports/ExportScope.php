<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

/**
 * What the requester could see when the export was requested (ADR 035 items 10, 11 and 12). An export runs on
 * the queue with no signed-in user, so it runs with this, never with anything the client sends.
 */
final readonly class ExportScope
{
    /**
     * @param  ?list<string>  $terminals  Null for every terminal.
     * @param  list<string>  $permissions  The requester's permissions.
     */
    public function __construct(
        public string $userUlid,
        public string $displayName,
        public ?array $terminals,
        public array $permissions,
    ) {}

    /** @param list<string> $any */
    public function holdsAny(array $any): bool
    {
        return array_intersect($any, $this->permissions) !== [];
    }

    /** @return array{user: string, name: string, terminals: ?list<string>, permissions: list<string>} */
    public function toArray(): array
    {
        return ['user' => $this->userUlid, 'name' => $this->displayName, 'terminals' => $this->terminals, 'permissions' => $this->permissions];
    }

    /** @param array{user: string, name: string, terminals: ?list<string>, permissions: list<string>} $a */
    public static function fromArray(array $a): self
    {
        return new self($a['user'], $a['name'], $a['terminals'], $a['permissions']);
    }
}
