<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Support;

use Illuminate\Contracts\Foundation\Application;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\PermissionChecker;

/** Binds the HTTP test doubles: an actor and a permission checker that allows `test.sample`. */
final class HttpTestDoubles
{
    public static function signIn(Application $app, string $actorUlid = FixedActorResolver::DEFAULT_ULID): void
    {
        $app->instance(ActorResolver::class, new FixedActorResolver($actorUlid));
        $app->instance(PermissionChecker::class, new AllowListPermissionChecker(['test.sample']));
    }
}
