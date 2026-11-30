<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

use Illuminate\Auth\AuthenticationException;
use Modules\Shared\Application\Exceptions\Forbidden;

/** Server-side authorization for application services (AC-01, AC-03). */
interface Authorizer
{
    /**
     * @throws AuthenticationException when nobody is signed in.
     * @throws Forbidden when the permission is missing.
     */
    public function require(string $permission): void;

    /** Object-level check: the policy decides for this subject. Same exceptions as require(). */
    public function requireFor(Policy $policy, string $ability, mixed $subject): void;
}
