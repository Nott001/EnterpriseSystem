<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Support;

use Modules\Shared\Application\ActorResolver;

/** Test double: a signed-in actor with a fixed ULID. */
final class FixedActorResolver implements ActorResolver
{
    public const DEFAULT_ULID = '01JD5Z8Q3N4M6P7R8S9T0V1W2X';

    public function __construct(private readonly string $ulid = self::DEFAULT_ULID) {}

    public function currentUserUlid(): ?string
    {
        return $this->ulid;
    }

    public function currentRoles(): array
    {
        return ['TESTER'];
    }
}
