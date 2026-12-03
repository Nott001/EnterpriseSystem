<?php

declare(strict_types=1);

namespace Modules\Privacy;

use Modules\Privacy\Contracts\NoticeAcknowledgments;
use Modules\Privacy\Infrastructure\DatabaseNoticeAcknowledgments;
use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Settings\Contracts\SettingType;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        NoticeAcknowledgments::class => DatabaseNoticeAcknowledgments::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // DATA-01: the DSAR due period is configurable; the floor and ceiling are enforced by the schema.
        $schema = $this->app->make(SettingsSchema::class);
        $days = config('privacy.dsar_due_working_days');
        $schema->define(new SettingDefinition(
            'privacy', 'dsar_due_working_days', SettingType::Int, $days['default'], min: $days['min'], max: $days['max'],
        ));
    }
}
