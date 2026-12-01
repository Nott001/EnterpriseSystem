<?php

declare(strict_types=1);

namespace Modules\Catalog\Application;

use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** The Catalog module's stable error codes (spec 08 §5, ADR 029). */
final class CatalogErrors
{
    public static function field(string $field, string $message, string $code = 'VALIDATION_FAILED'): DomainRuleViolation
    {
        return new DomainRuleViolation($code, $message, ['errors' => [$field => [$message]]]);
    }

    /** @param array<string, list<string>> $errors */
    public static function fields(array $errors, string $code = 'VALIDATION_FAILED'): DomainRuleViolation
    {
        $count = count($errors);

        return new DomainRuleViolation($code, $count === 1 ? '1 field needs attention.' : "{$count} fields need attention.", ['errors' => $errors]);
    }

    public static function skuTaken(): Conflict
    {
        return new Conflict('CATALOG_SKU_TAKEN', 'Another product already uses this SKU.', ['errors' => ['sku' => ['Another product already uses this SKU.']]]);
    }

    public static function taken(string $field, string $message): Conflict
    {
        return new Conflict('CONFLICT', $message, ['errors' => [$field => [$message]]]);
    }

    public static function productInUse(string $message): Conflict
    {
        return new Conflict('CATALOG_PRODUCT_IN_USE', $message);
    }

    public static function profileInUse(): Conflict
    {
        return new Conflict('CATALOG_PROFILE_IN_USE', 'Terminals use this profile. Remove it from their assignments first.');
    }

    public static function contrast(string $field): DomainRuleViolation
    {
        return self::field($field, 'Choose a darker colour: white text needs a contrast of at least 4.5:1.', 'CATALOG_THEME_CONTRAST');
    }
}
