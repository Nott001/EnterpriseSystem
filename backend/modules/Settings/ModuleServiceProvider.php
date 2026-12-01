<?php

declare(strict_types=1);

namespace Modules\Settings;

use Illuminate\Support\Facades\Event;
use Modules\Settings\Application\CachedSettingsReader;
use Modules\Settings\Application\CompanyLogoStorage;
use Modules\Settings\Application\CoreSettings;
use Modules\Settings\Application\ImageReencoder;
use Modules\Settings\Application\InMemorySettingsSchema;
use Modules\Settings\Application\MarkdownRenderer;
use Modules\Settings\Application\PrivacyNoticeStore;
use Modules\Settings\Application\SettingsGroupStore;
use Modules\Settings\Application\SettingsStore;
use Modules\Settings\Contracts\Events\SettingsChanged;
use Modules\Settings\Contracts\PrivacyNotices;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Settings\Infrastructure\CommonMarkRenderer;
use Modules\Settings\Infrastructure\DatabasePrivacyNotices;
use Modules\Settings\Infrastructure\DatabaseSettingsGroupStore;
use Modules\Settings\Infrastructure\DatabaseSettingsStore;
use Modules\Settings\Infrastructure\ForgetChangedSetting;
use Modules\Settings\Infrastructure\GdImageReencoder;
use Modules\Settings\Infrastructure\S3CompanyLogoStorage;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        SettingsSchema::class => InMemorySettingsSchema::class,
        SettingsStore::class => DatabaseSettingsStore::class,
        SettingsGroupStore::class => DatabaseSettingsGroupStore::class,
        PrivacyNotices::class => DatabasePrivacyNotices::class,
        PrivacyNoticeStore::class => DatabasePrivacyNotices::class,
        MarkdownRenderer::class => CommonMarkRenderer::class,
        ImageReencoder::class => GdImageReencoder::class,
        CompanyLogoStorage::class => S3CompanyLogoStorage::class,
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
