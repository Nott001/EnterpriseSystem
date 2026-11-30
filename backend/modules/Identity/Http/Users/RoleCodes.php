<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Users;

use Illuminate\Validation\Rules\In;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;

final class RoleCodes
{
    /** Validation rule: one of the seeded role codes. */
    public static function rule(): In
    {
        return new In(array_keys(app(RoleRepository::class)->idsByCode()));
    }
}
