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
 * Staging demo additions to the demo catalog (ADR 038, 039): a picture for every product without one, through the
 * same image pipeline as an upload (its photo when `database/demo-photos` has one, else a drawn tile), and the demo
 * cashiers and supervisors assigned to the demo terminals. Run after CatalogDemoMoreSeeder and IdentityDemoSeeder.
 * Safe to repeat. Accounts not linked to an employee are left off the terminals (ADR 040 item 3).
 */
final class CatalogDemoExtrasSeeder extends Seeder
{
    /** terminal code => usernames */
    public const STAFF = [
        'T01' => ['demo.cashier1', 'demo.cashier2', 'demo.supervisor'],
        'T02' => ['demo.cashier3', 'demo.supervisor'],
        'T03' => ['demo.cashier4', 'demo.supervisor2'],
        'T04' => ['demo.cashier5', 'demo.supervisor2'],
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
            $bytes = DemoPictures::photo((string) $product->sku) ?? DemoPictures::product((string) $product->sku, (string) $product->name);
            $this->images->replace($product, 'image_key', CatalogImages::PRODUCT_SIZES, $bytes, 'image', 'product.image_updated', ProductCatalog::SUBJECT);
        });

        foreach (self::STAFF as $code => $usernames) {
            $terminal = TerminalRecord::query()->where('code', $code)->first();
            if ($terminal === null) {
                continue;
            }
            $ulids = array_values(array_filter(array_map(fn (string $u): ?string => $this->users->ulidForUsername($u), $usernames)));
            $current = DB::table('cat_terminal_users')->where('terminal_id', $terminal->id)->pluck('user_ulid')->map(fn ($u) => (string) $u)->all();
            // Only accounts linked to an employee may hold a terminal (ADR 040 item 3); older unlinked assignments are dropped.
            $linked = array_filter(array_unique([...$current, ...$ulids]), fn (string $u): bool => $this->users->employeeUlidFor($u) !== null);
            $this->terminals->assignUsers($terminal, array_values($linked));
        }
    }
}
