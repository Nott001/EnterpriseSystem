<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/**
 * Every user account as an access review sees it (spec 11 §3.4, AC-07, ADR 035 item 17). Callers enforce their
 * own permissions. Times are ISO 8601 UTC.
 */
interface AccessReviewSource
{
    /**
     * @return list<array{user_ulid: string, username: string, display_name: string, status: string, roles: list<string>, permission_count: int, privileged: bool, mfa_enrolled: bool, last_login_at: ?string, employee_ulid: ?string, last_role_change_at: ?string}> By username.
     */
    public function snapshot(): array;
}
