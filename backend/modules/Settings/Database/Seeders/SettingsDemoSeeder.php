<?php

declare(strict_types=1);

namespace Modules\Settings\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Settings\Application\SettingsWriter;
use Modules\Settings\Application\UploadCompanyLogo;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Infrastructure\Demo\DemoPictures;
use RuntimeException;

/**
 * Company details and a drawn logo for the staging demo (ADR 039), through the settings writer and the logo upload
 * pipeline. It fills only what is still blank, so details an administrator typed in are kept. The company, TIN and
 * address are invented; contacts use example.com. Safe to repeat.
 */
final class SettingsDemoSeeder extends Seeder
{
    /** Settings may not depend on Identity, so the demo environments are repeated here (DemoActor::ENVIRONMENTS). */
    private const ENVIRONMENTS = ['local', 'staging', 'testing'];

    private const COMPANY = [
        'trade_name' => 'OmniMart Food Hall (demo)',
        'address' => '88 Mabini St., Barangay San Isidro, Quezon City, Metro Manila 1100',
        'tin' => '123456789000',
        'contact_email' => 'hello@example.com',
        'contact_phone' => '(02) 8123 4567',
        'receipt_header' => 'OmniMart Food Hall — VAT Reg. TIN 123-456-789-000 (demo)',
        'receipt_footer' => 'This is a demo receipt, not an official receipt.',
    ];

    public function run(): void
    {
        if (! app()->environment(self::ENVIRONMENTS)) {
            throw new RuntimeException('Demo data runs only in local, staging and testing.');
        }
        $settings = app(SettingsReader::class);
        $blank = array_filter(self::COMPANY, fn (string $value, string $key): bool => trim((string) $settings->get('company', $key)) === '', ARRAY_FILTER_USE_BOTH);
        if ($blank !== []) {
            app(SettingsWriter::class)->write('company', $blank, null, 'settings.updated');
        }
        if (trim((string) $settings->get('company', 'logo_key')) === '') {
            app(UploadCompanyLogo::class)->handle(DemoPictures::logo());
        }
    }
}
