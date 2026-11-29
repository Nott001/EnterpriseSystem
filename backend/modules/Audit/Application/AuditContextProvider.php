<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

interface AuditContextProvider
{
    public function context(): AuditContext;
}
