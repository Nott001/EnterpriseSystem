<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

enum AuditOutcome: string
{
    case Success = 'success';
    case Denied = 'denied';
    case Failed = 'failed';
}
