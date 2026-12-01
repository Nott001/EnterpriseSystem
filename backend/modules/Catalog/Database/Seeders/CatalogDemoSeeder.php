<?php

declare(strict_types=1);

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Products\ProductCatalog;
use Modules\Catalog\Application\Profiles\PageEditor;
use Modules\Catalog\Application\Profiles\ProfileBuilder;
use Modules\Catalog\Application\Publishing\ProfilePublisher;
use Modules\Catalog\Application\Terminals\Terminals;
use Modules\Catalog\Infrastructure\Persistence\ProfileRecord;
use RuntimeException;

/**
 * Demo catalog (spec 08 §6, ADR 029 item 19), local and staging only: the Food, Books and Pizza profiles,
 * terminals T01 (Food) and T02 (Books, Pizza), each profile published as version 1. It creates no users and
 * assigns no cashiers. It goes through the application services, so the data passes the same rules as the
 * builder. It runs once: if the Food profile exists, it does nothing. All names, prices and ISBNs are synthetic.
 */
final class CatalogDemoSeeder extends Seeder
{
    public const ENVIRONMENTS = ['local', 'staging', 'testing'];

    /** Recorded as the publisher of demo versions: a seeder has no signed-in user (01b xref is not null). */
    public const SEED_ACTOR = '00000000000000000000000000';

    public function __construct(
        private readonly ProductCatalog $products,
        private readonly ProfileBuilder $profiles,
        private readonly PageEditor $pages,
        private readonly ProfilePublisher $publisher,
        private readonly Terminals $terminals,
    ) {}

    public function run(): void
    {
        if (! app()->environment(self::ENVIRONMENTS)) {
            throw new RuntimeException('The catalog demo seeder runs only in local and staging (01b §9.7).');
        }
        if (DB::table('cat_profiles')->where('slug', 'food')->exists()) {
            return;
        }

        $food = $this->food();
        $books = $this->books();
        $pizza = $this->pizza();

        $t01 = $this->terminals->create(['code' => 'T01', 'name' => 'Food counter', 'location' => 'Ground floor']);
        $this->terminals->assignProfiles($t01, [['profile_id' => $food, 'is_default' => true]]);
        $t02 = $this->terminals->create(['code' => 'T02', 'name' => 'Books and pizza', 'location' => 'Second floor']);
        $this->terminals->assignProfiles($t02, [['profile_id' => $books, 'is_default' => true], ['profile_id' => $pizza, 'is_default' => false]]);
    }

    private function food(): string
    {
        $meals = [
            $this->item('MEAL-BFA', 'Breakfast Meal A', 9130),
            $this->item('MEAL-BFB', 'Breakfast Meal B', 10500),
            $this->item('MEAL-DVA', 'Double Value Meal A', 19100),
            $this->item('MEAL-PASTA', 'Pasta Meal', 9800),
            $this->item('MEAL-FCA', 'Family Combo Meal A', 99900),
        ];
        $chicken = $this->item('CHK-PC', 'Fried chicken (1 pc)', 8500);
        $rice = $this->item('RICE', 'Plain rice', 2500);
        $drinks = [
            $this->item('DRK-ICETEA', 'Iced tea', 4500),
            $this->item('DRK-COLA', 'Cola', 5000),
            $this->item('DRK-COFFEE', 'Brewed coffee', 3500),
        ];
        $familyDouble = $this->bundle('BND-FDB', 'Family Double Bucket', 100000, 200000, [[$chicken, 8], [$rice, 4]]);
        $double = $this->bundle('BND-DB', 'Double Bucket', 129900, 150000, [[$chicken, 12], [$rice, 6], [$drinks[0], 2]]);

        $profile = $this->profiles->create(['name' => 'Food', 'theme_color' => '#B3261E']);
        $profile = $this->profiles->update($profile, ['discount_type_ids' => $this->discountTypes(['SENIOR', 'EMPLOYEE', 'REGULAR', 'NONE']),
            'receipt_footer' => 'Thank you! Demo data only.']);
        $this->place($profile, 'Meals', [...$meals, $chicken, $rice]);
        $this->place($profile, 'Drinks', $drinks);
        $this->place($profile, 'Bundles', [$familyDouble, $double]);

        return $this->publish($profile);
    }

    private function books(): string
    {
        $profile = $this->profiles->create(['name' => 'Books', 'theme_color' => '#1F4E79']);
        $profile = $this->profiles->update($profile, ['attribute_schema' => [
            ['key' => 'author', 'label' => 'Author', 'type' => 'text', 'required' => true, 'show_on_tile' => true, 'show_on_receipt' => true],
            ['key' => 'isbn', 'label' => 'ISBN', 'type' => 'text', 'format' => 'isbn', 'max_length' => 17, 'show_on_receipt' => true],
        ]]);
        // Synthetic ISBN-13s with valid check digits; authors are invented.
        $fiction = [
            ['BK-F001', 'The Lantern Keeper', 49500, 'Mara Dizon', '9789710000012'],
            ['BK-F002', 'Rain over Intramuros', 55000, 'Paolo Reyes', '9789710000029'],
            ['BK-F003', 'The Salt Road', 42000, 'Lea Manalo', '9789710000036'],
        ];
        $nonFiction = [
            ['BK-N001', 'Small Shop Bookkeeping', 65000, 'Ramon Cruz', '9789710000043'],
            ['BK-N002', 'Cooking with Coconut', 38000, 'Tess Aquino', '9789710000050'],
            ['BK-N003', 'A Field Guide to Island Birds', 72000, 'Jun Bautista', '9789710000067'],
        ];
        foreach (['Fiction' => $fiction, 'Non-fiction' => $nonFiction] as $name => $rows) {
            $page = $this->pages->create($this->fresh($profile), ['name' => $name, 'layout' => ['columns' => 3]]);
            $this->pages->replaceItems($page, array_map(fn (array $r): array => [
                'product_id' => $this->item($r[0], $r[1], $r[2]),
                'attributes' => ['author' => $r[3], 'isbn' => $r[4]],
            ], $rows));
        }

        return $this->publish($profile);
    }

    private function pizza(): string
    {
        $size = [['name' => 'Size', 'min_select' => 1, 'max_select' => 1, 'options' => [
            ['name' => 'S', 'price_delta_centavos' => 0],
            ['name' => 'M', 'price_delta_centavos' => 8000],
            ['name' => 'L', 'price_delta_centavos' => 12000],
        ]]];
        $pizzas = [];
        foreach ([['PZ-MARG', 'Margherita', 29900], ['PZ-PEPP', 'Pepperoni', 34900], ['PZ-HAW', 'Hawaiian', 32900]] as [$sku, $name, $price]) {
            $product = $this->products->create(['type' => 'item', 'sku' => $sku, 'name' => "{$name} pizza", 'base_price_centavos' => $price]);
            $this->products->replaceModifiers($product, $size);
            $pizzas[] = $product->ulid;
        }

        $profile = $this->profiles->create(['name' => 'Pizza', 'theme_color' => '#2E7D32']);
        $this->place($profile, 'Pizzas', [...$pizzas, $this->item('DRK-PZCOLA', 'Cola (1.5 L)', 9500)]);

        return $this->publish($profile);
    }

    private function item(string $sku, string $name, int $price): string
    {
        return $this->products->create(['type' => 'item', 'sku' => $sku, 'name' => $name, 'base_price_centavos' => $price])->ulid;
    }

    /** @param list<array{0: string, 1: int}> $components */
    private function bundle(string $sku, string $name, int $price, int $discountPpm, array $components): string
    {
        $bundle = $this->products->create(['type' => 'bundle', 'sku' => $sku, 'name' => $name, 'base_price_centavos' => $price, 'bundle_discount_ppm' => $discountPpm]);
        $this->products->replaceComponents($bundle, array_map(fn (array $c): array => ['product_id' => $c[0], 'qty' => $c[1]], $components));

        return $bundle->ulid;
    }

    /** @param list<string> $productUlids */
    private function place(ProfileRecord $profile, string $name, array $productUlids): void
    {
        $page = $this->pages->create($this->fresh($profile), ['name' => $name]);
        $this->pages->replaceItems($page, array_map(fn (string $ulid): array => ['product_id' => $ulid], $productUlids));
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function discountTypes(array $codes): array
    {
        return array_values(DB::table('cat_discount_types')->whereIn('code', $codes)->orderBy('code')->pluck('ulid')->map(fn ($u) => (string) $u)->all());
    }

    private function fresh(ProfileRecord $profile): ProfileRecord
    {
        return $this->profiles->find($profile->ulid);
    }

    private function publish(ProfileRecord $profile): string
    {
        $profile = $this->fresh($profile);
        $this->publisher->publish($profile, $profile->version, 'Demo data', self::SEED_ACTOR);

        return $profile->ulid;
    }
}
