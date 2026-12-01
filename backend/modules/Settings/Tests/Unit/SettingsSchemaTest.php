<?php

declare(strict_types=1);

use Modules\Settings\Application\InMemorySettingsSchema;
use Modules\Settings\Contracts\SettingDefinition;
use Modules\Settings\Contracts\SettingType;

it('returns a defined setting', function (): void {
    $schema = new InMemorySettingsSchema;
    $definition = new SettingDefinition('pos', 'copies', SettingType::Int, 1, min: 1, max: 3);
    $schema->define($definition);

    expect($schema->definition('pos', 'copies'))->toBe($definition)
        ->and($schema->has('pos', 'copies'))->toBeTrue()
        ->and($schema->has('pos', 'other'))->toBeFalse();
});

it('throws for an undefined setting', function (): void {
    expect(fn () => (new InMemorySettingsSchema)->definition('pos', 'missing'))->toThrow(InvalidArgumentException::class);
});

it('allows the same definition twice but not a conflicting one', function (): void {
    $schema = new InMemorySettingsSchema;
    $schema->define(new SettingDefinition('pos', 'copies', SettingType::Int, 1));
    $schema->define(new SettingDefinition('pos', 'copies', SettingType::Int, 1));

    expect(fn () => $schema->define(new SettingDefinition('pos', 'copies', SettingType::Int, 2)))
        ->toThrow(LogicException::class);
});

it('lists the definitions of a group in definition order, and the groups', function (): void {
    $schema = new InMemorySettingsSchema;
    $schema->define(new SettingDefinition('pos', 'copies', SettingType::Int, 1));
    $schema->define(new SettingDefinition('company', 'legal_name', SettingType::String, 'X'));
    $schema->define(new SettingDefinition('pos', 'flag', SettingType::Bool, false));

    expect(array_map(fn ($d) => $d->key, $schema->group('pos')))->toBe(['copies', 'flag'])
        ->and($schema->group('none'))->toBe([])
        ->and($schema->groups())->toBe(['pos', 'company']);
});
