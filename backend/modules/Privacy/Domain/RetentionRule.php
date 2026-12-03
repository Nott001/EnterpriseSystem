<?php

declare(strict_types=1);

namespace Modules\Privacy\Domain;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** One active version of a retention category (ADR 036 items 13–15). */
final readonly class RetentionRule
{
    /** Statutory floors that the DPO may not go below (ADR 036 item 14). */
    public const FLOORS = [
        'payroll.records' => 3650,
        'reporting.payroll_entries' => 3650,
        'sales.discount_references' => 3650,
        'employees.master' => 3650,
        'audit.archive' => 3650,
        'audit.logs' => 365,
    ];

    public function __construct(
        public string $category,
        public int $retainDays,
        public string $action,
        public string $basisNote,
        public int $version,
    ) {}

    public static function floor(string $category): int
    {
        return self::FLOORS[$category] ?? 0;
    }

    public static function assertAtLeastFloor(string $category, int $retainDays): void
    {
        $floor = self::floor($category);

        if ($retainDays < $floor) {
            throw new DomainRuleViolation(
                'RETENTION_BELOW_FLOOR',
                "This category must be kept for at least {$floor} days.",
                ['category' => $category, 'floor_days' => $floor],
            );
        }
    }
}
