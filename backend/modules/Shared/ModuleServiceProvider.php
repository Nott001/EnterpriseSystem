<?php

declare(strict_types=1);

namespace Modules\Shared;

use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\PermissionChecker;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;
use Modules\Shared\Infrastructure\Database\SchemaMacros;
use Modules\Shared\Infrastructure\DatabaseTransactionManager;
use Modules\Shared\Infrastructure\DenyAllPermissionChecker;
use Modules\Shared\Infrastructure\LaravelEventBus;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;
use Modules\Shared\Infrastructure\NullActorResolver;
use Modules\Shared\Infrastructure\SymfonyUlidGenerator;
use Modules\Shared\Infrastructure\SystemClock;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        Clock::class => SystemClock::class,
        UlidGenerator::class => SymfonyUlidGenerator::class,
        ActorResolver::class => NullActorResolver::class,
        PermissionChecker::class => DenyAllPermissionChecker::class,
        EventBus::class => LaravelEventBus::class,
        TransactionManager::class => DatabaseTransactionManager::class,
    ];

    public function register(): void
    {
        SchemaMacros::register();
    }
}
