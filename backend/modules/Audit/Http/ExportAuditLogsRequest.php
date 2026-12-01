<?php

declare(strict_types=1);

namespace Modules\Audit\Http;

use Modules\Audit\Application\AuditLogFilter;
use Modules\Shared\Http\StrictFormRequest;

/** POST /audit-logs/export: the list's filters as a JSON body. Unknown fields are refused. */
final class ExportAuditLogsRequest extends StrictFormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return array_fill_keys(AuditLogFilter::FIELDS, ['sometimes', 'nullable', 'string', 'max:100']);
    }
}
