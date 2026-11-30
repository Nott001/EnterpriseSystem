<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Auth;

use Illuminate\Auth\AuthenticationException;
use Modules\Identity\Contracts\Authorizer;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\Contracts\Policy;
use Modules\Shared\Application\Exceptions\Forbidden;

final readonly class CurrentUserAuthorizer implements Authorizer
{
    public function __construct(private CurrentUser $current) {}

    public function require(string $permission): void
    {
        $identity = $this->current->identity() ?? throw new AuthenticationException;
        if (! $identity->can($permission)) {
            throw new Forbidden;
        }
    }

    public function requireFor(Policy $policy, string $ability, mixed $subject): void
    {
        $identity = $this->current->identity() ?? throw new AuthenticationException;
        if (! $policy->allows($identity, $ability, $subject)) {
            throw new Forbidden;
        }
    }
}
