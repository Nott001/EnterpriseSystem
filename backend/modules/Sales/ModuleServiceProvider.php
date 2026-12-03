<?php

declare(strict_types=1);

namespace Modules\Sales;

use Modules\Sales\Contracts\SalesReader;
use Modules\Sales\Infrastructure\Console\ReceiptBurstCommand;
use Modules\Sales\Infrastructure\DatabaseSalesReader;
use Modules\Sales\Privacy\DiscountReferenceRetentionHandler;
use Modules\Sales\Privacy\SalesAnonymizer;
use Modules\Sales\Privacy\SalesAuthorizationRetentionHandler;
use Modules\Sales\Privacy\SalesPersonalData;
use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Settings\Contracts\SettingType;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        SalesReader::class => DatabaseSalesReader::class,
    ];

    /** Permit numbers on a BIR-accredited receipt: letters, digits, spaces, - and /. */
    private const PERMIT_PATTERN = '/^[A-Za-z0-9 \/-]*$/';

    public function boot(): void
    {
        parent::boot();

        $this->app->tag([DiscountReferenceRetentionHandler::class, SalesAuthorizationRetentionHandler::class], 'privacy.retention_handlers');
        $this->app->tag([SalesAnonymizer::class], 'privacy.anonymizers');
        $this->app->tag([SalesPersonalData::class], 'privacy.providers');

        if ($this->app->runningInConsole() && $this->app->environment('testing')) {
            $this->commands([ReceiptBurstCommand::class]);
        }

        // The `pos` settings group (ADR 030 item 10), shown as the "POS" tab on the Settings page.
        $schema = $this->app->make(SettingsSchema::class);
        $schema->define(new SettingDefinition('pos', 'variance_threshold_centavos', SettingType::Int, 10_000, min: 0, max: 1_000_000));
        $schema->define(new SettingDefinition('pos', 'refund_window_days', SettingType::Int, 7, min: 0, max: 90));
        $schema->define(new SettingDefinition('pos', 'bir_accredited', SettingType::Bool, false));
        foreach (['ptu_number', 'accreditation_number', 'min', 'serial_number'] as $key) {
            $schema->define(new SettingDefinition('pos', $key, SettingType::String, '', min: 0, max: 40,
                pattern: self::PERMIT_PATTERN, patternMessage: 'Use letters, digits, spaces, - and /.'));
        }
    }
}
