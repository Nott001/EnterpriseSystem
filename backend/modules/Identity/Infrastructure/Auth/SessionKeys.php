<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Auth;

/** Session attribute names used by Identity. Times are unix seconds from the Clock. */
final class SessionKeys
{
    public const STAGE = 'auth.stage';

    /** iam_users.id of a sign-in waiting for MFA (only while STAGE = pending_mfa). */
    public const PENDING_USER_ID = 'auth.pending_user_id';

    public const STARTED_AT = 'auth.started_at';

    public const LAST_ACTIVITY_AT = 'auth.last_activity_at';

    /** Step-up re-authentication is valid until this time (AUTH-07). */
    public const REAUTH_UNTIL = 'auth.reauth_until';

    /** POS terminal bound by Sales after an assignment check (spec 09 §2, ADR 030 item 5). */
    public const TERMINAL_ULID = 'auth.terminal_ulid';

    /** "View as" (ADR 040 item 6): array{target_id: int, until: int} while an admin views the app as another user. */
    public const VIEW_AS = 'auth.view_as';
}
