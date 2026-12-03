<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

/** Reads the active rule for a category. Implemented by Privacy and consumed by every anonymizer. */
interface RetentionRules
{
    public function active(string $category): ?RetentionCategory;
}
