<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain;

/**
 * Publish rules (spec 08 §2) over a draft snapshot (see Snapshot for the shape). Returns every problem at once so
 * the builder can show them inline; an empty list means the draft can be published.
 */
final class PublishValidator
{
    public const INCOMPATIBLE_TAX_MODE = 'CATALOG_DISCOUNT_INCOMPATIBLE_TAX_MODE';

    public const THEME_CONTRAST = 'CATALOG_THEME_CONTRAST';

    /**
     * @param  array<string, mixed>  $draft
     * @return list<Problem>
     */
    public static function validate(array $draft): array
    {
        $problems = [];
        /** @var array<string, mixed> $profile */
        $profile = $draft['profile'];
        if (! ThemeContrast::passes((string) $profile['theme_color'])) {
            $problems[] = new Problem('profile.theme_color', 'The theme colour needs a contrast of at least 4.5:1 with white text.', self::THEME_CONTRAST);
        }
        if (! in_array('CASH', (array) $profile['payment_methods'], true)) {
            $problems[] = new Problem('profile.payment_methods', 'Cash must always be accepted.');
        }

        foreach ((array) $draft['discount_types'] as $i => $type) {
            if (! $type['active']) {
                $problems[] = new Problem("discount_types.{$i}", "The discount type {$type['code']} is inactive. Activate it or remove it from this profile.");
            }
            if ($type['kind'] === 'statutory_senior_pwd' && $profile['tax_mode'] !== 'vat_inclusive') {
                $problems[] = new Problem("discount_types.{$i}", "{$type['code']} needs the VAT-inclusive tax mode.", self::INCOMPATIBLE_TAX_MODE);
            }
        }

        $pages = (array) $draft['pages'];
        if ($pages === []) {
            $problems[] = new Problem('pages', 'Add at least one subpage.');
        }
        $schema = AttributeSchema::fromStored($profile['attribute_schema']);
        foreach ($pages as $p => $page) {
            foreach ((array) $page['items'] as $i => $item) {
                $at = "pages.{$p}.items.{$i}";
                $name = (string) $item['name'];
                if (! $item['active']) {
                    $problems[] = new Problem("{$at}.product_id", "{$name} is archived. Remove it or restore the product.");
                }
                if ((int) $item['price_centavos'] <= 0) {
                    $problems[] = new Problem("{$at}.price_centavos", "{$name} needs a price above zero.");
                }
                if ($item['tile_color'] !== null && ! ThemeContrast::passes((string) $item['tile_color'])) {
                    $problems[] = new Problem("{$at}.tile_color", "The tile colour for {$name} needs a contrast of at least 4.5:1 with white text.", self::THEME_CONTRAST);
                }
                foreach ((array) $item['modifier_groups'] as $g => $group) {
                    $needed = max(1, (int) $group['min_select']);
                    if ((int) $group['min_select'] > 0 && count((array) $group['options']) < $needed) {
                        $problems[] = new Problem("{$at}.modifier_groups.{$g}", "{$name}: the required group {$group['name']} needs at least {$needed} active option(s).");
                    }
                }
                if ($item['type'] === 'bundle') {
                    if ((array) $item['components'] === []) {
                        $problems[] = new Problem("{$at}.components", "The bundle {$name} has no components.");
                    }
                    foreach ((array) $item['components'] as $c => $component) {
                        if (! $component['active']) {
                            $problems[] = new Problem("{$at}.components.{$c}", "The bundle {$name} contains the archived product {$component['name']}.");
                        }
                    }
                }
                foreach ($schema->check(is_array($item['attributes']) ? $item['attributes'] : null, "{$at}.attributes") as $problem) {
                    $problems[] = new Problem($problem->path, "{$name}: {$problem->message}", $problem->code);
                }
            }
        }

        return $problems;
    }
}
