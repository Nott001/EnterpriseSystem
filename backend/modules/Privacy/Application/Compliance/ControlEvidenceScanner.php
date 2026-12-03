<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Compliance;

use Symfony\Component\Finder\Finder;

/**
 * Finds tests tagged with Pest groups named `control:<ID>` (ADR 037 item 28). A file-level
 * `pest()->group('control:…')` covers every test in the file ("path (n tests)"); a group on one test gives
 * "path › test name".
 */
final class ControlEvidenceScanner
{
    /**
     * @param  list<string>  $dirs  Absolute directories to scan.
     * @return array<string, list<string>> control ID => evidence lines, sorted
     */
    public static function scan(array $dirs, string $relativeTo): array
    {
        $found = [];
        foreach ((new Finder)->files()->in($dirs)->name('*Test.php')->sortByName() as $info) {
            $source = $info->getContents();
            if (! str_contains($source, 'control:')) {
                continue;
            }
            $path = ltrim(str_replace($relativeTo, '', $info->getRealPath() ?: ''), '/');
            $tests = self::tests($source);
            if (preg_match('/^pest\(\)->group\(([^\n]*)\);$/m', $source, $fileGroup) === 1
                && preg_match_all("/'control:([A-Z]+-\\d{2})'/", $fileGroup[1], $ids) > 0) {
                foreach ($ids[1] as $id) {
                    $found[$id][] = sprintf('`%s` (%d %s)', $path, count($tests), count($tests) === 1 ? 'test' : 'tests');
                }
            }
            foreach ($tests as [$name, $body]) {
                if (preg_match_all("/['\"]control:([A-Z]+-\\d{2})['\"]/", $body, $m) > 0) {
                    foreach (array_unique($m[1]) as $id) {
                        $found[$id][] = "`{$path}` › {$name}";
                    }
                }
            }
        }
        foreach ($found as &$lines) {
            $lines = array_values(array_unique($lines));
            sort($lines);
        }

        return $found;
    }

    /** @return list<array{0: string, 1: string}> Each `it()`/`test()` name with its source up to the next one. */
    private static function tests(string $source): array
    {
        preg_match_all("/^(?:it|test)\\(\\s*(['\"])(.+?)\\1/m", $source, $m, PREG_OFFSET_CAPTURE);
        $tests = [];
        $count = count($m[0]);
        for ($i = 0; $i < $count; $i++) {
            $start = $m[0][$i][1];
            $end = $i + 1 < $count ? $m[0][$i + 1][1] : strlen($source);
            $tests[] = [stripslashes($m[2][$i][0]), substr($source, $start, $end - $start)];
        }

        return $tests;
    }
}
