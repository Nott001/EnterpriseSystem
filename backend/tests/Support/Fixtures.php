<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Loads the shared calculation fixtures (`shared/fixtures/<domain>/<name>.json`, spec 04 §8)
 * that PHP and JavaScript must both compute identically. Each file is a JSON array of
 * `{ "name": string, "rule_set"?: string, "input": object, "expected": any }`.
 */
final class Fixtures
{
    public static function root(): string
    {
        return dirname(__DIR__, 3).'/shared/fixtures';
    }

    /**
     * Every fixture file, as `<domain>/<name>` keys, sorted.
     *
     * @return list<string>
     */
    public static function files(): array
    {
        $root = self::root();
        $files = array_map(
            static fn (string $path): string => substr($path, strlen($root) + 1, -strlen('.json')),
            glob($root.'/*/*.json') ?: [],
        );
        sort($files);

        return $files;
    }

    /**
     * One file as a Pest dataset keyed by case name: `name => [input, expected]`.
     *
     * @return array<string, array{0: array<string, mixed>, 1: mixed}>
     */
    public static function load(string $file): array
    {
        if (preg_match('#^[a-z0-9-]+/[a-z0-9-]+$#', $file) !== 1) {
            throw new \RuntimeException("Fixture name must look like <domain>/<name>, got {$file}.");
        }
        $path = self::root()."/{$file}.json";
        $json = is_file($path) ? file_get_contents($path) : false;
        if ($json === false) {
            throw new \RuntimeException("Fixture file {$file} not found under ".self::root().'.');
        }

        return self::parse($file, $json);
    }

    /**
     * Every case of every file: `"<file> › <name>" => [file, input, expected]`.
     *
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: mixed}>
     */
    public static function all(): array
    {
        $dataset = [];
        foreach (self::files() as $file) {
            foreach (self::load($file) as $name => [$input, $expected]) {
                $dataset["{$file} › {$name}"] = [$file, $input, $expected];
            }
        }

        return $dataset;
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: mixed}>
     */
    public static function parse(string $file, string $json): array
    {
        try {
            $cases = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException("Fixture {$file} is not valid JSON: {$e->getMessage()}", 0, $e);
        }
        if (! is_array($cases) || ! array_is_list($cases)) {
            throw new \RuntimeException("Fixture {$file} must be a JSON list of cases.");
        }

        $dataset = [];
        foreach ($cases as $i => $case) {
            if (! is_array($case) || ! isset($case['name']) || ! is_string($case['name']) || $case['name'] === '') {
                throw new \RuntimeException("Fixture {$file} case #{$i} needs a non-empty name.");
            }
            $name = $case['name'];
            if (! isset($case['input']) || ! is_array($case['input'])) {
                throw new \RuntimeException("Fixture {$file} case \"{$name}\" needs an input object.");
            }
            if (! array_key_exists('expected', $case)) {
                throw new \RuntimeException("Fixture {$file} case \"{$name}\" needs an expected value.");
            }
            if (array_key_exists($name, $dataset)) {
                throw new \RuntimeException("Fixture {$file} has a duplicate case name \"{$name}\".");
            }
            $dataset[$name] = [$case['input'], $case['expected']];
        }

        return $dataset;
    }
}
