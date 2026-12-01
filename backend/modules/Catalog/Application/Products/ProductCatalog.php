<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Products;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\CatalogAudit;
use Modules\Catalog\Application\CatalogErrors;
use Modules\Catalog\Infrastructure\Persistence\ModifierGroupRecord;
use Modules\Catalog\Infrastructure\Persistence\ModifierOptionRecord;
use Modules\Catalog\Infrastructure\Persistence\ProductRecord;
use Modules\Catalog\Infrastructure\Persistence\Versioned;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\UlidGenerator;

/**
 * The product library (spec 08 §2–3): items and bundles, modifier groups and bundle components. Products are never
 * deleted, only archived (ADR 029 item 5); the type is fixed at creation. Prices are integer centavos (VAL-07 caps
 * them at ₱10,000,000.00 in the request rules).
 */
final readonly class ProductCatalog
{
    public const SUBJECT = 'product';

    public const MAX_GROUPS = 10;

    public const MAX_OPTIONS = 20;

    public const MAX_COMPONENTS = 20;

    public function __construct(
        private TransactionManager $transactions,
        private Versioned $versioned,
        private CatalogAudit $audit,
        private UlidGenerator $ulids,
    ) {}

    /** @param array{type: string, sku: string, barcode?: string|null, name: string, description?: string|null, base_price_centavos: int, bundle_discount_ppm?: int|null, discount_eligible?: bool, active?: bool} $input */
    public function create(array $input): ProductRecord
    {
        return $this->transactions->run(function () use ($input): ProductRecord {
            $bundle = $input['type'] === 'bundle';
            $product = new ProductRecord;
            $product->ulid = $this->ulids->generate()->value;
            $product->type = $input['type'];
            $product->sku = $input['sku'];
            $product->barcode = self::blankToNull($input['barcode'] ?? null);
            $product->name = trim($input['name']);
            $product->description = self::blankToNull($input['description'] ?? null);
            $product->base_price_centavos = $input['base_price_centavos'];
            $product->bundle_discount_ppm = $bundle ? ($input['bundle_discount_ppm'] ?? 0) : null;
            // Bundles are not eligible for customer discounts unless set (spec 08 §2).
            $product->discount_eligible = $input['discount_eligible'] ?? ! $bundle;
            $product->active = $input['active'] ?? true;
            if (! $bundle && ($input['bundle_discount_ppm'] ?? null) !== null) {
                throw CatalogErrors::field('bundle_discount_ppm', 'Only bundles have a bundle discount.');
            }
            $this->unique(fn () => $this->versioned->save($product));
            $this->audit->created('product.created', self::SUBJECT, $product->ulid, self::snapshot($product));

            return $product;
        });
    }

    /** @param array<string, mixed> $input Validated PATCH fields. */
    public function update(ProductRecord $product, array $input): ProductRecord
    {
        return $this->transactions->run(function () use ($product, $input): ProductRecord {
            $before = self::snapshot($product);
            foreach (['sku', 'base_price_centavos', 'discount_eligible', 'active'] as $field) {
                if (array_key_exists($field, $input)) {
                    $product->setAttribute($field, $input[$field]);
                }
            }
            foreach (['barcode', 'description'] as $field) {
                if (array_key_exists($field, $input)) {
                    $product->setAttribute($field, self::blankToNull(is_string($input[$field]) ? $input[$field] : null));
                }
            }
            if (array_key_exists('name', $input) && is_string($input['name'])) {
                $product->name = trim($input['name']);
            }
            if (array_key_exists('bundle_discount_ppm', $input)) {
                if ($product->type !== 'bundle') {
                    throw CatalogErrors::field('bundle_discount_ppm', 'Only bundles have a bundle discount.');
                }
                $product->bundle_discount_ppm = is_int($input['bundle_discount_ppm']) ? $input['bundle_discount_ppm'] : 0;
            }
            if ($before['active'] && ! $product->active) {
                $this->assertNotInActiveBundle($product);
            }
            $this->unique(fn () => $this->versioned->save($product));
            $this->audit->changed('product.updated', self::SUBJECT, $product->ulid, $before, self::snapshot($product));

            return $product;
        });
    }

    public function archive(ProductRecord $product): ProductRecord
    {
        return $this->transactions->run(function () use ($product): ProductRecord {
            if (! $product->active) {
                return $product;
            }
            $this->assertNotInActiveBundle($product);
            $product->active = false;
            $this->versioned->save($product);
            $this->audit->event('product.archived', self::SUBJECT, $product->ulid, ['active' => true], ['active' => false]);

            return $product;
        });
    }

    /**
     * Full replace of the modifier groups. Option IDs are new on every save; published snapshots keep the old ones.
     *
     * @param  list<array{name: string, min_select: int, max_select: int, options: list<array{name: string, price_delta_centavos: int, active?: bool}>}>  $groups
     */
    public function replaceModifiers(ProductRecord $product, array $groups): ProductRecord
    {
        return $this->transactions->run(function () use ($product, $groups): ProductRecord {
            $before = self::modifierSummary($product->id);
            $errors = [];
            foreach ($groups as $g => $group) {
                if ($group['max_select'] < $group['min_select']) {
                    $errors["groups.{$g}.max_select"] = ['The maximum must be at least the minimum.'];
                }
                $names = array_map(fn (array $o) => mb_strtolower(trim($o['name'])), $group['options']);
                if (count(array_unique($names)) !== count($names)) {
                    $errors["groups.{$g}.options"] = ['Option names in a group must be unique.'];
                }
            }
            if ($errors !== []) {
                throw CatalogErrors::fields($errors);
            }
            ModifierGroupRecord::query()->where('product_id', $product->id)->delete(); // options cascade
            foreach ($groups as $g => $input) {
                $group = new ModifierGroupRecord;
                $group->ulid = $this->ulids->generate()->value;
                $group->product_id = $product->id;
                $group->name = trim($input['name']);
                $group->min_select = $input['min_select'];
                $group->max_select = $input['max_select'];
                $group->sort = $g;
                $group->save();
                foreach ($input['options'] as $o => $optionInput) {
                    $option = new ModifierOptionRecord;
                    $option->ulid = $this->ulids->generate()->value;
                    $option->group_id = $group->id;
                    $option->name = trim($optionInput['name']);
                    $option->price_delta_centavos = $optionInput['price_delta_centavos'];
                    $option->sort = $o;
                    $option->active = $optionInput['active'] ?? true;
                    $option->save();
                }
            }
            $this->versioned->touch($product);
            $this->audit->changed('product.modifiers_replaced', self::SUBJECT, $product->ulid, ['modifiers' => $before], ['modifiers' => self::modifierSummary($product->id)]);

            return $product;
        });
    }

    /** @param list<array{product_id: string, qty: int}> $components */
    public function replaceComponents(ProductRecord $bundle, array $components): ProductRecord
    {
        return $this->transactions->run(function () use ($bundle, $components): ProductRecord {
            if ($bundle->type !== 'bundle') {
                throw CatalogErrors::field('components', 'Only bundles have components.');
            }
            $ulids = array_column($components, 'product_id');
            if (count(array_unique($ulids)) !== count($ulids)) {
                throw CatalogErrors::field('components', 'List each product once; use the quantity for more.');
            }
            /** @var array<string, ProductRecord> $products */
            $products = ProductRecord::query()->whereIn('ulid', $ulids === [] ? [''] : $ulids)->get()->keyBy('ulid')->all();
            $errors = [];
            foreach ($components as $i => $component) {
                $product = $products[$component['product_id']] ?? null;
                if ($product === null) {
                    $errors["components.{$i}.product_id"] = ['This product does not exist.'];
                } elseif ($product->type !== 'item') {
                    $errors["components.{$i}.product_id"] = ['A bundle can contain items only, not other bundles.'];
                } elseif (! $product->active) {
                    $errors["components.{$i}.product_id"] = ['This product is archived.'];
                }
            }
            if ($errors !== []) {
                throw CatalogErrors::fields($errors);
            }
            $before = self::componentSummary($bundle->id);
            DB::table('cat_bundle_components')->where('bundle_id', $bundle->id)->delete();
            DB::table('cat_bundle_components')->insert(array_map(fn (array $c) => [
                'bundle_id' => $bundle->id, 'product_id' => $products[$c['product_id']]->id, 'qty' => $c['qty'],
            ], $components));
            $this->versioned->touch($bundle);
            $this->audit->changed('product.components_replaced', self::SUBJECT, $bundle->ulid, ['components' => $before], ['components' => self::componentSummary($bundle->id)]);

            return $bundle;
        });
    }

    public function find(string $ulid): ProductRecord
    {
        return ProductRecord::query()->where('ulid', $ulid)->first() ?? throw new NotFound;
    }

    private function assertNotInActiveBundle(ProductRecord $product): void
    {
        $bundles = DB::table('cat_bundle_components as c')->join('cat_products as b', 'b.id', '=', 'c.bundle_id')
            ->where('c.product_id', $product->id)->where('b.active', true)->orderBy('b.name')->pluck('b.name')->all();
        if ($bundles !== []) {
            throw CatalogErrors::productInUse('This product is in the active bundle(s) '.implode(', ', $bundles).'. Remove it from them first.');
        }
    }

    private function unique(callable $save): void
    {
        try {
            $save();
        } catch (UniqueConstraintViolationException $e) {
            if (str_contains($e->getMessage(), 'uq_cat_products_barcode')) {
                throw CatalogErrors::taken('barcode', 'Another product already uses this barcode.');
            }
            throw CatalogErrors::skuTaken();
        }
    }

    /** @return array<string, mixed> */
    public static function snapshot(ProductRecord $product): array
    {
        return [
            'type' => $product->type, 'sku' => $product->sku, 'barcode' => $product->barcode, 'name' => $product->name,
            'description' => $product->description, 'base_price_centavos' => (int) $product->base_price_centavos,
            'bundle_discount_ppm' => $product->bundle_discount_ppm === null ? null : (int) $product->bundle_discount_ppm,
            'discount_eligible' => (bool) $product->discount_eligible, 'active' => (bool) $product->active,
        ];
    }

    /** @return list<string> e.g. "Size [1-1]: Small +0, Large +4000" */
    private static function modifierSummary(int $productId): array
    {
        $lines = [];
        foreach (ModifierGroupRecord::query()->where('product_id', $productId)->orderBy('sort')->get() as $group) {
            $options = ModifierOptionRecord::query()->where('group_id', $group->id)->orderBy('sort')->get()
                ->map(fn (ModifierOptionRecord $o) => $o->name.' +'.$o->price_delta_centavos.($o->active ? '' : ' (off)'))->all();
            $lines[] = "{$group->name} [{$group->min_select}-{$group->max_select}]: ".implode(', ', $options);
        }

        return $lines;
    }

    /** @return list<string> e.g. "CHK-1 x8" */
    private static function componentSummary(int $bundleId): array
    {
        return array_values(DB::table('cat_bundle_components as c')->join('cat_products as p', 'p.id', '=', 'c.product_id')
            ->where('c.bundle_id', $bundleId)->orderBy('p.sku')->get(['p.sku', 'c.qty'])
            ->map(fn ($r) => "{$r->sku} x{$r->qty}")->all());
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
