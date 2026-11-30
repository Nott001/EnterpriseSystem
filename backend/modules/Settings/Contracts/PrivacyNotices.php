<?php

declare(strict_types=1);

namespace Modules\Settings\Contracts;

/** Read side of sys_privacy_notices for other modules (Privacy's acknowledgment gate, ADR 026 item 13). */
interface PrivacyNotices
{
    /** The newest published notice, or null when none has been published yet. */
    public function current(): ?PrivacyNotice;
}
