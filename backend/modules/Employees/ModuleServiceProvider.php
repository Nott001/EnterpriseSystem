<?php

declare(strict_types=1);

namespace Modules\Employees;

use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Employees\Application\EmployeeFields;
use Modules\Employees\Application\Photos\EmployeePhotoStorage;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Employees\Contracts\EmployeeExportRows;
use Modules\Employees\Infrastructure\DatabaseEmployeeDirectory;
use Modules\Employees\Infrastructure\EmployeeExportAdapter;
use Modules\Employees\Infrastructure\EmployeeLookupAdapter;
use Modules\Employees\Infrastructure\S3EmployeePhotoStorage;
use Modules\Employees\Privacy\EmployeeAnonymizer;
use Modules\Employees\Privacy\EmployeeBlockRetentionHandler;
use Modules\Employees\Privacy\EmployeeMasterRetentionHandler;
use Modules\Employees\Privacy\EmployeePersonalData;
use Modules\Employees\Privacy\PhotoConsentWithdrawal;
use Modules\Identity\Contracts\EmployeeLookup;
use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Settings\Contracts\SettingType;
use Modules\Shared\Infrastructure\ModuleServiceProvider as BaseModuleServiceProvider;

final class ModuleServiceProvider extends BaseModuleServiceProvider
{
    /**
     * Literal characters A–Z, 0–9, "-", "_" and "/", the tokens {YYYY} and {YY}, and exactly one {seq:N} with N from
     * 3 to 6 (ADR 028 item 5). No token renders longer than it is written, so a pattern of at most 20 characters
     * gives an employee number of at most 20 (01b CODE(20)) until the counter outgrows its width.
     */
    public const NUMBER_PATTERN = '/^(?:[A-Z0-9_\/-]|\{YYYY\}|\{YY\})*\{seq:[3-6]\}(?:[A-Z0-9_\/-]|\{YYYY\}|\{YY\})*$/';

    /** @var array<class-string, class-string> */
    public array $singletons = [
        EmployeeDirectory::class => DatabaseEmployeeDirectory::class,
        EmployeeExportRows::class => EmployeeExportAdapter::class,
        EmployeePhotoStorage::class => S3EmployeePhotoStorage::class,
        // Registered before Identity (providers load alphabetically); Identity binds its null lookup with singletonIf.
        EmployeeLookup::class => EmployeeLookupAdapter::class,
    ];

    public function boot(): void
    {
        parent::boot();

        $this->app->tag([EmployeeBlockRetentionHandler::class, EmployeeMasterRetentionHandler::class], 'privacy.retention_handlers');
        $this->app->tag([EmployeeAnonymizer::class], 'privacy.anonymizers');
        $this->app->tag([EmployeePersonalData::class], 'privacy.providers');
        $this->app->tag([PhotoConsentWithdrawal::class], 'privacy.consent_withdrawal_handlers');

        $schema = $this->app->make(SettingsSchema::class);
        $schema->define(new SettingDefinition(
            'employees', 'number_pattern', SettingType::String, 'EMP-{YYYY}-{seq:4}', min: 1, max: 20,
            pattern: self::NUMBER_PATTERN,
            patternMessage: 'Use capital letters, digits, - _ / and the tokens {YYYY}, {YY} and one {seq:3} to {seq:6}.',
        ));
        $schema->define(new SettingDefinition('employees', 'min_hire_age', SettingType::Int, 18, min: 15, max: 30));

        // DATA-01: PI and SPI are redacted in audit changes; pay amounts are Confidential and kept (spec 07 §2).
        $this->app->make(ClassificationRegistry::class)->register(EmployeeFields::SUBJECT, EmployeeFields::classes());
    }
}
