<?php

declare(strict_types=1);

namespace Modules\Shared;

use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\Images\ImageReencoder;
use Modules\Shared\Application\PermissionChecker;
use Modules\Shared\Application\Security\BlindIndexer;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;
use Modules\Shared\Infrastructure\Database\SchemaMacros;
use Modules\Shared\Infrastructure\DatabaseTransactionManager;
use Modules\Shared\Infrastructure\DenyAllPermissionChecker;
use Modules\Shared\Infrastructure\Images\GdImageReencoder;
use Modules\Shared\Infrastructure\LaravelEventBus;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;
use Modules\Shared\Infrastructure\NullActorResolver;
use Modules\Shared\Infrastructure\Security\HmacBlindIndexer;
use Modules\Shared\Infrastructure\SymfonyUlidGenerator;
use Modules\Shared\Infrastructure\SystemClock;
use Modules\Shared\Privacy\IdempotencyKeyRetentionHandler;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        Clock::class => SystemClock::class,
        UlidGenerator::class => SymfonyUlidGenerator::class,
        EventBus::class => LaravelEventBus::class,
        TransactionManager::class => DatabaseTransactionManager::class,
        ImageReencoder::class => GdImageReencoder::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $this->app->tag([IdempotencyKeyRetentionHandler::class], 'privacy.retention_handlers');
    }

    public function register(): void
    {
        SchemaMacros::register();

        // Safe defaults when no module provides identity. Modules load alphabetically, so Identity has
        // already bound the real implementations by the time this runs; singletonIf keeps them.
        $this->app->singletonIf(ActorResolver::class, NullActorResolver::class);
        $this->app->singletonIf(PermissionChecker::class, DenyAllPermissionChecker::class);

        $this->app->singleton(BlindIndexer::class, fn () => new HmacBlindIndexer((string) config('security.blind_index_key')));
    }
}
