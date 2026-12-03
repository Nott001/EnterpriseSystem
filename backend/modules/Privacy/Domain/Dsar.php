<?php

declare(strict_types=1);

namespace Modules\Privacy\Domain;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** The DSAR status machine (spec 12 §2.1, ADR 037 item 5). */
final class Dsar
{
    public const TYPES = ['access', 'correction', 'objection', 'erasure', 'withdraw_consent'];

    public const STATUSES = ['received', 'verified', 'in_progress', 'completed', 'denied'];

    private const NEXT = [
        'received' => ['verified', 'denied'],
        'verified' => ['in_progress', 'completed', 'denied'],
        'in_progress' => ['completed', 'denied'],
        'completed' => [],
        'denied' => [],
    ];

    public static function assertTransition(string $from, string $to): null
    {
        if (! in_array($to, self::NEXT[$from] ?? [], true)) {
            throw new DomainRuleViolation('DSAR_INVALID_TRANSITION', "A request that is {$from} cannot become {$to}.");
        }

        return null;
    }

    public static function isOpen(string $status): bool
    {
        return in_array($status, ['received', 'verified', 'in_progress'], true);
    }

    public static function isVerified(string $status): bool
    {
        return in_array($status, ['verified', 'in_progress', 'completed'], true);
    }
}
