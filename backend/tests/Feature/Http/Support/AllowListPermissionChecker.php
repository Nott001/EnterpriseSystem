<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Support;

use Modules\Shared\Application\PermissionChecker;

/** Test double: allows only the listed permissions. */
final class AllowListPermissionChecker implements PermissionChecker
{
    /**
     * @param  list<string>  $allowed
     */
    public function __construct(private readonly array $allowed = ['test.sample']) {}

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->allowed, true);
    }
}
