<?php

declare(strict_types=1);

use App\Http\Middleware\RequirePermission;
use Illuminate\Http\Request;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\Exceptions\Forbidden;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Http\Support\AllowListPermissionChecker;

pest()->group('control:AC-01');

/** @param list<string> $granted */
function permissionMiddleware(array $granted): RequirePermission
{
    $actor = new class implements ActorResolver
    {
        public function currentUserUlid(): ?string
        {
            return '01KB0USR000000000000000001';
        }

        public function currentRoles(): array
        {
            return [];
        }
    };

    return new RequirePermission($actor, new AllowListPermissionChecker($granted));
}

function passes(RequirePermission $middleware, string ...$required): bool
{
    try {
        $middleware->handle(Request::create('/'), fn () => new Response('ok'), ...$required);

        return true;
    } catch (Forbidden) {
        return false;
    }
}

it('needs every comma-separated permission', function (): void {
    expect(passes(permissionMiddleware(['a', 'b']), 'a', 'b'))->toBeTrue()
        ->and(passes(permissionMiddleware(['a']), 'a', 'b'))->toBeFalse();
});

it('accepts either side of a|b, and still needs the other items', function (): void {
    expect(passes(permissionMiddleware(['b']), 'a|b'))->toBeTrue()
        ->and(passes(permissionMiddleware(['a']), 'a|b'))->toBeTrue()
        ->and(passes(permissionMiddleware(['c']), 'a|b'))->toBeFalse()
        ->and(passes(permissionMiddleware(['b']), 'a|b', 'c'))->toBeFalse()
        ->and(passes(permissionMiddleware(['b', 'c']), 'a|b', 'c'))->toBeTrue();
});

it('refuses an empty alternative list as a programming error', function (): void {
    expect(fn () => passes(permissionMiddleware(['a']), '|'))->toThrow(LogicException::class);
});
