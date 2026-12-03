<?php

declare(strict_types=1);

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Discounts\DiscountTypes;
use Modules\Catalog\Application\Products\ProductCatalog;
use Modules\Catalog\Application\Profiles\PageEditor;
use Modules\Catalog\Application\Profiles\ProfileBuilder;
use Modules\Catalog\Application\Publishing\ProfilePublisher;
use Modules\Catalog\Application\Terminals\Terminals;
use Modules\Catalog\Infrastructure\Persistence\ProfileRecord;
use Modules\Catalog\Infrastructure\Persistence\TerminalRecord;
use Modules\Identity\Contracts\DemoActor;
use RuntimeException;

/**
 * More of the staging demo catalog (ADR 039), after CatalogDemoSeeder: the Filipino Kitchen profile on T01, a café
 * on T03 and a mini-mart on T04, with modifiers, a bundle, card and e-wallet payments, VAT-inclusive pricing and two
 * more discount types. Everything goes through the builder services and is published as version 1. Pictures come
 * later from CatalogDemoExtrasSeeder. Runs once: it stops if the café profile exists. Names and prices are invented.
 */
final class CatalogDemoMoreSeeder extends Seeder
{
    private const ALL_METHODS = ['CASH', 'CARD_EXTERNAL', 'EWALLET_EXTERNAL'];

    public function __construct(
        private readonly ProductCatalog $products,
        private readonly ProfileBuilder $profiles,
        private readonly PageEditor $pages,
        private readonly ProfilePublisher $publisher,
        private readonly Terminals $terminals,
        private readonly DiscountTypes $discounts,
    ) {}

    public function run(): void
    {
        if (! app()->environment(DemoActor::ENVIRONMENTS)) {
            throw new RuntimeException('Demo data runs only in local, staging and testing.');
        }
        if (DB::table('cat_profiles')->where('slug', 'cafe')->exists()) {
            return;
        }

        foreach ([['STUDENT', 'Student', 50_000], ['LOYALTY', 'Loyalty card', 80_000]] as [$code, $name, $rate]) {
            if (! DB::table('cat_discount_types')->where('code', $code)->exists()) {
                $this->discounts->create(['code' => $code, 'name' => $name, 'kind' => 'percent_line', 'rate_ppm' => $rate]);
            }
        }

        $kitchen = $this->kitchen();
        $cafe = $this->cafe();
        $mart = $this->mart();

        $t01 = TerminalRecord::query()->where('code', 'T01')->first();
        if ($t01 !== null) {
            $current = DB::table('cat_terminal_profiles')->where('terminal_id', $t01->id)->get();
            $assigned = $current->map(fn ($row): array => [
                'profile_id' => (string) DB::table('cat_profiles')->where('id', $row->profile_id)->value('ulid'),
                'is_default' => (bool) $row->is_default,
            ])->all();
            $this->terminals->assignProfiles($t01, [...$assigned, ['profile_id' => $kitchen, 'is_default' => false]]);
        }
        $t03 = $this->terminals->create(['code' => 'T03', 'name' => 'Café counter', 'location' => 'Lobby']);
        $this->terminals->assignProfiles($t03, [['profile_id' => $cafe, 'is_default' => true]]);
        $t04 = $this->terminals->create(['code' => 'T04', 'name' => 'Mini-mart', 'location' => 'Basement']);
        $this->terminals->assignProfiles($t04, [['profile_id' => $mart, 'is_default' => true]]);
    }

    private function kitchen(): string
    {
        $profile = $this->profiles->create(['name' => 'Filipino Kitchen', 'theme_color' => '#BF360C',
            'payment_methods' => self::ALL_METHODS, 'discount_type_ids' => $this->discountTypes(['SENIOR', 'EMPLOYEE', 'STUDENT', 'NONE']),
            'receipt_footer' => 'Salamat po! Demo data only.']);
        $this->place($profile, 'Ulam', [
            $this->item('FK-ADOBO', 'Chicken adobo', 16_500), $this->item('FK-SINIGANG', 'Pork sinigang', 18_500),
            $this->item('FK-KAREKARE', 'Kare-kare', 22_000), $this->item('FK-LECHON', 'Lechon kawali', 19_500),
            $this->item('FK-SISIG', 'Pork sisig', 17_500), $this->item('FK-LUMPIA', 'Lumpia shanghai (8 pcs)', 12_000),
            $this->item('FK-PANCIT', 'Pancit canton', 14_500),
        ]);
        $this->place($profile, 'Silog', [
            $this->item('FK-TAPSILOG', 'Beef tapsilog', 15_500), $this->item('FK-LONGSILOG', 'Longganisa with egg', 14_000),
            $this->item('FK-GARLICRICE', 'Garlic fried rice', 4_500),
        ]);
        $this->place($profile, 'Merienda', [
            $this->item('FK-HALOHALO', 'Halo-halo', 12_500), $this->item('FK-FLAN', 'Leche flan', 7_500),
            $this->item('FK-TURON', 'Turon (2 pcs)', 5_000), $this->item('DRK-BUKO', 'Buko juice', 6_500),
            $this->item('DRK-CALAMANSI', 'Calamansi juice', 5_500),
        ]);

        return $this->publish($profile);
    }

    private function cafe(): string
    {
        $size = [['name' => 'Size', 'min_select' => 1, 'max_select' => 1, 'options' => [
            ['name' => 'Regular (12 oz)', 'price_delta_centavos' => 0],
            ['name' => 'Large (16 oz)', 'price_delta_centavos' => 2_500],
        ]], ['name' => 'Milk', 'min_select' => 0, 'max_select' => 1, 'options' => [
            ['name' => 'Oat milk', 'price_delta_centavos' => 3_000],
            ['name' => 'Soy milk', 'price_delta_centavos' => 2_000],
        ]], ['name' => 'Extras', 'min_select' => 0, 'max_select' => 2, 'options' => [
            ['name' => 'Extra shot', 'price_delta_centavos' => 4_000],
            ['name' => 'Vanilla syrup', 'price_delta_centavos' => 2_500],
        ]]];
        $drinks = [];
        foreach ([['CAF-ESPRESSO', 'Espresso', 9_500], ['CAF-AMERICANO', 'Americano', 11_000], ['CAF-LATTE', 'Café latte', 14_500],
            ['CAF-CAPPUCCINO', 'Cappuccino', 14_500], ['CAF-MOCHA', 'Mocha', 16_000], ['CAF-MATCHA', 'Matcha latte', 16_500],
            ['CAF-CHOCO', 'Hot chocolate', 13_500], ['CAF-ICEDCOFFEE', 'Iced coffee', 13_000]] as [$sku, $name, $price]) {
            $product = $this->products->create(['type' => 'item', 'sku' => $sku, 'name' => $name, 'base_price_centavos' => $price]);
            $this->products->replaceModifiers($product, $size);
            $drinks[] = $product->ulid;
        }
        $pastries = [
            $this->item('CAF-CROISSANT', 'Butter croissant', 9_500), $this->item('CAF-PANDESAL', 'Pandesal (6 pcs)', 6_000),
            $this->item('CAF-ENSAYMADA', 'Ensaymada', 7_500), $this->item('CAF-CINNAMON', 'Cinnamon roll', 11_000),
            $this->item('CAF-MUFFIN', 'Blueberry muffin', 9_000), $this->item('CAF-COOKIE', 'Chocolate chip cookie', 6_500),
            $this->item('CAF-DONUT', 'Glazed donut', 5_500), $this->item('CAF-BANANABREAD', 'Banana bread', 8_500),
        ];
        $cakes = [$this->item('CAF-CAKE', 'Chocolate cake slice', 15_500), $this->item('CAF-CHEESECAKE', 'Cheesecake slice', 17_500)];

        $profile = $this->profiles->create(['name' => 'Café', 'slug' => 'cafe', 'theme_color' => '#5D4037', 'tax_mode' => 'vat_inclusive',
            'payment_methods' => self::ALL_METHODS, 'discount_type_ids' => $this->discountTypes(['SENIOR', 'STUDENT', 'LOYALTY', 'NONE']),
            'receipt_header' => 'Demo Café — Lobby', 'receipt_footer' => 'See you tomorrow! Demo data only.']);
        $this->place($profile, 'Coffee and drinks', $drinks);
        $this->place($profile, 'Pastries', $pastries);
        $this->place($profile, 'Cakes', $cakes);

        return $this->publish($profile);
    }

    private function mart(): string
    {
        $eggs = $this->item('MM-EGGS', 'Fresh eggs (12)', 11_500);
        $bread = $this->item('MM-BREAD', 'White bread loaf', 7_800);
        $milk = $this->item('MM-MILK', 'Fresh milk (1 L)', 10_500);
        $produce = [
            $this->item('MM-BANANA', 'Bananas (1 kg)', 8_000), $this->item('MM-MANGO', 'Mangoes (1 kg)', 18_000),
            $this->item('MM-APPLE', 'Red apples (1 kg)', 22_000), $this->item('MM-TOMATO', 'Tomatoes (1 kg)', 9_000),
            $this->item('MM-ONION', 'Red onions (1 kg)', 16_000), $this->item('MM-GARLIC', 'Garlic (250 g)', 6_500),
            $this->item('MM-CARROT', 'Carrots (1 kg)', 9_500), $this->item('MM-POTATO', 'Potatoes (1 kg)', 11_000),
        ];
        $pantry = [
            $this->item('MM-RICE5', 'Rice (5 kg)', 29_500), $eggs, $bread, $milk,
            $this->item('MM-SARDINES', 'Sardines in tomato sauce', 2_800), $this->item('MM-NOODLES', 'Instant noodles', 1_600),
            $this->item('MM-SUGAR', 'Brown sugar (1 kg)', 8_500), $this->item('MM-COFFEEBEANS', 'Coffee beans (250 g)', 32_000),
        ];
        $snacks = [
            $this->item('MM-WATER', 'Bottled water (500 mL)', 2_000), $this->item('MM-CHOCO', 'Chocolate bar', 6_500),
            $this->item('MM-CHIPS', 'Potato chips', 4_500),
        ];
        $pack = $this->products->create(['type' => 'bundle', 'sku' => 'BND-BFPACK', 'name' => 'Breakfast pack', 'base_price_centavos' => 27_500, 'bundle_discount_ppm' => 80_000]);
        $this->products->replaceComponents($pack, [['product_id' => $eggs, 'qty' => 1], ['product_id' => $bread, 'qty' => 1], ['product_id' => $milk, 'qty' => 1]]);

        $profile = $this->profiles->create(['name' => 'Mini-mart', 'theme_color' => '#00695C', 'tax_mode' => 'vat_inclusive',
            'payment_methods' => self::ALL_METHODS, 'discount_type_ids' => $this->discountTypes(['SENIOR', 'LOYALTY', 'NONE']),
            'receipt_footer' => 'Keep your receipt for returns within 7 days. Demo data only.']);
        $this->place($profile, 'Fruit and vegetables', $produce);
        $this->place($profile, 'Pantry', [...$pantry, $pack->ulid]);
        $this->place($profile, 'Snacks and drinks', $snacks);

        return $this->publish($profile);
    }

    private function item(string $sku, string $name, int $price): string
    {
        return $this->products->create(['type' => 'item', 'sku' => $sku, 'name' => $name, 'base_price_centavos' => $price])->ulid;
    }

    /** @param list<string> $productUlids */
    private function place(ProfileRecord $profile, string $name, array $productUlids): void
    {
        $page = $this->pages->create($this->profiles->find($profile->ulid), ['name' => $name]);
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

    private function publish(ProfileRecord $profile): string
    {
        $profile = $this->profiles->find($profile->ulid);
        $this->publisher->publish($profile, $profile->version, 'Demo data', CatalogDemoSeeder::SEED_ACTOR);

        return $profile->ulid;
    }
}
