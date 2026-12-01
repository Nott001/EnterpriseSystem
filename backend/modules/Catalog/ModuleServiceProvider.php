<?php

declare(strict_types=1);

namespace Modules\Catalog;

use Modules\Catalog\Application\Images\CatalogImageStorage;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Infrastructure\DatabaseCatalogReader;
use Modules\Catalog\Infrastructure\S3CatalogImageStorage;
use Modules\Catalog\Infrastructure\TerminalsUserAccountExtension;
use Modules\Identity\Contracts\UserAccountExtensionSlot;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        CatalogReader::class => DatabaseCatalogReader::class,
        CatalogImageStorage::class => S3CatalogImageStorage::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // "Terminals this user can operate" on the User Accounts page (spec 05 extension slot, ADR 029 item 3).
        $this->app->make(UserAccountExtensionSlot::class)->register($this->app->make(TerminalsUserAccountExtension::class));
    }
}
