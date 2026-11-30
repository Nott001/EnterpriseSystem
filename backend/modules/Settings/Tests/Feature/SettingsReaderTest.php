<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Settings\Contracts\Events\SettingsChanged;
use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Settings\Contracts\SettingsSchema;
use Modules\Settings\Contracts\SettingType;

beforeEach(function (): void {
    $schema = app(SettingsSchema::class);
    $schema->define(new SettingDefinition('pos', 'max_discount_ppm', SettingType::Int, 100000, min: 0, max: 1000000));
    $schema->define(new SettingDefinition('pos', 'receipt_footer', SettingType::String, 'Thank you!', max: 200));
});

function storeSetting(string $group, string $key, string $json): void
{
    DB::table('sys_settings')->updateOrInsert(
        ['group' => $group, 'key' => $key],
        ['value' => $json, 'version' => 1, 'updated_at' => '2026-11-30 00:00:00.000000'],
    );
}

function settingQueries(): int
{
    return count(array_filter(DB::getQueryLog(), fn (array $q): bool => str_contains($q['query'], 'sys_settings')));
}

it('returns the default when no row is stored', function (): void {
    expect(app(SettingsReader::class)->get('pos', 'max_discount_ppm'))->toBe(100000);
});

it('returns a valid stored value', function (): void {
    storeSetting('pos', 'max_discount_ppm', '250000');

    expect(app(SettingsReader::class)->get('pos', 'max_discount_ppm'))->toBe(250000);
});

it('falls back to the default and warns, without the value, when a stored value is invalid', function (string $json): void {
    Log::spy();
    storeSetting('pos', 'max_discount_ppm', $json);

    expect(app(SettingsReader::class)->get('pos', 'max_discount_ppm'))->toBe(100000);

    Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($json): bool {
        return $context['group'] === 'pos' && $context['key'] === 'max_discount_ppm'
            && ! str_contains($message.json_encode($context), trim($json, '"'));
    });
})->with(['out of bounds' => '2000000', 'wrong type' => '"abcdef"']);

it('throws for an undefined key', function (): void {
    expect(fn () => app(SettingsReader::class)->get('pos', 'no_such_key'))->toThrow(InvalidArgumentException::class);
});

it('caches values for the rest of the request', function (): void {
    storeSetting('pos', 'max_discount_ppm', '250000');
    $reader = app(SettingsReader::class);
    DB::enableQueryLog();

    $reader->get('pos', 'max_discount_ppm');
    $reader->get('pos', 'max_discount_ppm');
    app(SettingsReader::class)->get('pos', 'max_discount_ppm');

    expect(settingQueries())->toBe(1);
});

it('re-reads a key after SettingsChanged, and only that key', function (): void {
    storeSetting('pos', 'max_discount_ppm', '250000');
    $reader = app(SettingsReader::class);
    $reader->get('pos', 'max_discount_ppm');
    $reader->get('pos', 'receipt_footer');

    storeSetting('pos', 'max_discount_ppm', '300000');
    event(new SettingsChanged('pos', 'max_discount_ppm'));
    DB::enableQueryLog();

    expect($reader->get('pos', 'max_discount_ppm'))->toBe(300000)
        ->and($reader->get('pos', 'receipt_footer'))->toBe('Thank you!')
        ->and(settingQueries())->toBe(1);
});

it('starts a fresh cache for the next request', function (): void {
    app(SettingsReader::class)->get('pos', 'max_discount_ppm');
    app()->forgetScopedInstances();
    DB::enableQueryLog();

    app(SettingsReader::class)->get('pos', 'max_discount_ppm');

    expect(settingQueries())->toBe(1);
});
