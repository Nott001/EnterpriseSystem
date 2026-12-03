<?php

declare(strict_types=1);

pest()->group('control:VAL-02');

// 01 §2: Domain layers are framework-free. Modules are read from disk so new ones are covered automatically.
$modules = array_map('basename', glob(dirname(__DIR__, 2).'/modules/*', GLOB_ONLYDIR) ?: []);

it('finds all ten modules', function () use ($modules): void {
    expect($modules)->toHaveCount(10)->toContain('Shared', 'Audit', 'Settings');
});

foreach ($modules as $module) {
    arch("{$module} domain does not use Laravel")
        ->expect("Modules\\{$module}\\Domain")
        ->not->toUse('Illuminate');
}
