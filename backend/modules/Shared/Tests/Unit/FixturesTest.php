<?php

declare(strict_types=1);

use Tests\Fixtures\FixtureRunners;
use Tests\Support\Fixtures;

it('has a runner for every fixture file', function (): void {
    $files = Fixtures::files();

    expect($files)->not->toBeEmpty()
        ->and(array_values(array_diff($files, array_keys(FixtureRunners::map()))))->toBe([]);
});

it('has a fixture file for every runner', function (): void {
    expect(array_values(array_diff(array_keys(FixtureRunners::map()), Fixtures::files())))->toBe([]);
});

it('computes every shared fixture case', function (string $file, array $input, mixed $expected): void {
    $runner = FixtureRunners::map()[$file] ?? null;
    expect($runner)->not->toBeNull("No runner for {$file}");

    expect($runner($input))->toBe($expected);
})->with(Fixtures::all());

it('loads one file as a dataset keyed by case name', function (): void {
    $dataset = Fixtures::load('money/div-round-half-up');

    expect($dataset)->toHaveKey('5/2 rounds half away from zero')
        ->and($dataset['5/2 rounds half away from zero'])->toBe([['num' => 5, 'den' => 2], 3]);
});

it('rejects a missing fixture file', function (): void {
    Fixtures::load('money/does-not-exist');
})->throws(RuntimeException::class, 'money/does-not-exist');

it('rejects fixture names that leave the fixture root', function (): void {
    Fixtures::load('../README');
})->throws(RuntimeException::class);

it('rejects malformed fixture files', function (string $json, string $message): void {
    expect(fn () => Fixtures::parse('test/bad', $json))->toThrow(RuntimeException::class, $message);
})->with([
    'not JSON' => ['{', 'JSON'],
    'not a list' => ['{"a":1}', 'list'],
    'case without name' => ['[{"input":{},"expected":1}]', 'name'],
    'case without input' => ['[{"name":"x","expected":1}]', 'input'],
    'case without expected' => ['[{"name":"x","input":{}}]', 'expected'],
    'duplicate name' => ['[{"name":"x","input":{},"expected":1},{"name":"x","input":{},"expected":1}]', 'duplicate'],
]);
