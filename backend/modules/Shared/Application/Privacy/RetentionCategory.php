<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

use InvalidArgumentException;

/** The active retention rule for one category. */
final readonly class RetentionCategory
{
    public const ACTIONS = ['anonymize', 'archive', 'block', 'delete'];

    public function __construct(
        public string $category,
        public int $retainDays,
        public string $action,
        public string $basisNote = '',
        public int $version = 1,
    ) {
        if ($retainDays < 0) {
            throw new InvalidArgumentException('Retention days cannot be negative.');
        }

        if (! in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException("Unknown retention action: {$action}.");
        }

        if ($version < 1) {
            throw new InvalidArgumentException('A retention rule version starts at 1.');
        }
    }
}
