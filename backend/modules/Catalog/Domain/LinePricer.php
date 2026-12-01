<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain;

use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * Prices a snapshot item with the chosen modifier options (spec 08 §5 `priceLine`). Each group's selection count
 * must lie between its min_select and max_select; an option may be chosen once. Integer centavos only.
 */
final class LinePricer
{
    public const MODIFIERS_INVALID = 'CATALOG_MODIFIERS_INVALID';

    /**
     * @param  array<string, mixed>  $item  A snapshot item (see DraftSnapshotBuilder).
     * @param  list<string>  $optionIds
     */
    public static function price(array $item, array $optionIds): PricedLine
    {
        if (count($optionIds) !== count(array_unique($optionIds))) {
            throw self::invalid('Each option can be chosen once.');
        }
        $chosen = array_flip($optionIds);
        $modifiers = [];
        $unit = (int) $item['price_centavos'];
        foreach ((array) $item['modifier_groups'] as $group) {
            $count = 0;
            foreach ((array) $group['options'] as $option) {
                if (isset($chosen[$option['id']])) {
                    unset($chosen[$option['id']]);
                    $count++;
                    $delta = (int) $option['price_delta_centavos'];
                    $unit += $delta;
                    $modifiers[] = ['group' => (string) $group['name'], 'option_id' => (string) $option['id'], 'name' => (string) $option['name'], 'price_delta_centavos' => $delta];
                }
            }
            if ($count < (int) $group['min_select'] || $count > (int) $group['max_select']) {
                throw self::invalid("Choose {$group['min_select']} to {$group['max_select']} option(s) for {$group['name']}.");
            }
        }
        if ($chosen !== []) {
            throw self::invalid('An option does not belong to this item.');
        }

        return new PricedLine(
            (string) $item['product_id'],
            (string) $item['type'],
            (string) $item['sku'],
            (string) $item['name'],
            (int) $item['price_centavos'],
            $unit,
            isset($item['bundle_discount_ppm']) ? (int) $item['bundle_discount_ppm'] : null,
            (bool) $item['discount_eligible'],
            $modifiers,
            array_values(array_map(fn (array $c) => [
                'product_id' => (string) $c['product_id'], 'sku' => (string) $c['sku'], 'name' => (string) $c['name'], 'qty' => (int) $c['qty'],
            ], (array) $item['components'])),
        );
    }

    private static function invalid(string $message): DomainRuleViolation
    {
        return new DomainRuleViolation(self::MODIFIERS_INVALID, $message, ['errors' => ['modifier_option_ids' => [$message]]]);
    }
}
