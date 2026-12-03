<?php

declare(strict_types=1);

namespace Modules\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Application\Images\CatalogImages;
use Modules\Catalog\Application\Products\ProductCatalog;
use Modules\Catalog\Application\Terminals\Terminals;
use Modules\Catalog\Infrastructure\Persistence\ProductRecord;
use Modules\Catalog\Infrastructure\Persistence\TerminalRecord;
use Modules\Identity\Contracts\DemoActor;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Shared\Infrastructure\Demo\DemoPictures;
use RuntimeException;

/**
 * Staging demo additions to the demo catalog (ADR 038): a drawn picture for every product without one, through the
 * same image pipeline as an upload, and the demo cashiers and supervisor assigned to the demo terminals. Run after
 * CatalogDemoSeeder and IdentityDemoSeeder. Safe to repeat.
 */
final class CatalogDemoExtrasSeeder extends Seeder
{
    /** terminal code => usernames */
    public const STAFF = [
        'T01' => ['demo.cashier1', 'demo.cashier2', 'demo.supervisor'],
        'T02' => ['demo.cashier3', 'demo.supervisor'],
    ];

    public function __construct(
        private readonly CatalogImages $images,
        private readonly Terminals $terminals,
        private readonly UserDirectory $users,
    ) {}

    public function run(): void
    {
        if (! app()->environment(DemoActor::ENVIRONMENTS)) {
            throw new RuntimeException('Demo data runs only in local, staging and testing.');
        }

        ProductRecord::query()->whereNull('image_key')->orderBy('id')->each(function (ProductRecord $product): void {
            $bytes = DemoPictures::product((string) $product->sku, (string) $product->name);
            $this->images->replace($product, 'image_key', CatalogImages::PRODUCT_SIZES, $bytes, 'image', 'product.image_updated', ProductCatalog::SUBJECT);
        });

        foreach (self::STAFF as $code => $usernames) {
            $terminal = TerminalRecord::query()->where('code', $code)->first();
            if ($terminal === null) {
                continue;
            }
            $ulids = array_values(array_filter(array_map(fn (string $u): ?string => $this->users->ulidForUsername($u), $usernames)));
            $current = DB::table('cat_terminal_users')->where('terminal_id', $terminal->id)->pluck('user_ulid')->map(fn ($u) => (string) $u)->all();
            $this->terminals->assignUsers($terminal, array_values(array_unique([...$current, ...$ulids])));
        }
    }
}
