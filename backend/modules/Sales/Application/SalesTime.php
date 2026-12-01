<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

/** Stored UTC times (`Y-m-d H:i:s.u`) as ISO 8601 with milliseconds and Z, the API format. */
final class SalesTime
{
    public static function iso(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }
}
