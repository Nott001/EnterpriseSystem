<?php

declare(strict_types=1);

namespace Modules\Settings;

use Illuminate\Support\Facades\Event;
use Modules\Settings\Application\CachedSettingsReader;
use Modules\Settings\Application\CoreSettings;
use Modules\Settings\Application\InMemorySettingsSchema;
use Modules\Settings\Application\SettingsStore;
use Modules\Settings\Contracts\Events\SettingsChanged;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Settings\Infrastructure\DatabaseSettingsStore;
use Modules\Settings\Infrastructure\ForgetChangedSetting;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        SettingsSchema::class => InMemorySettingsSchema::class,
        SettingsStore::class => DatabaseSettingsStore::class,
    ];

    public function register(): void
    {
        // One cache per request: the reader and its interface share the scoped instance.
        $this->app->scoped(CachedSettingsReader::class);
        $this->app->alias(CachedSettingsReader::class, SettingsReader::class);
    }

    public function boot(): void
    {
        parent::boot();

        Event::listen(SettingsChanged::class, ForgetChangedSetting::class);

        CoreSettings::register($this->app->make(SettingsSchema::class));
    }
}
