<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

/** Data classification of a field (DATA-01). Drives redaction in the audit trail. */
enum FieldClassification: string
{
    case Public = 'public';
    case Internal = 'internal';
    case Confidential = 'confidential';
    case PI = 'pi';
    case SPI = 'spi';

    /** PI and SPI values never reach the audit trail; the row only shows that they changed. */
    public function isRedactedInAudit(): bool
    {
        return $this === self::PI || $this === self::SPI;
    }
}
