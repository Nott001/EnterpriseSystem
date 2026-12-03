<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Compliance;

/** Control IDs, their text and the framework mapping from 03-security-compliance.md (ADR 037 item 29). */
final class ControlCatalog
{
    /** @return array<string, array{text: string, group: string}> */
    public static function controls(string $markdown): array
    {
        preg_match_all('/^\| ((?:[A-Z]+)-\d{2}) \| (.+?) \|\s*$/m', $markdown, $m, PREG_SET_ORDER);
        $controls = [];
        foreach ($m as [, $id, $text]) {
            $controls[$id] = ['text' => trim($text), 'group' => explode('-', $id)[0]];
        }

        return $controls;
    }

    /**
     * The "Mapping summary" table: control group => OWASP, ISO, SOC 2, PCI, RA 10173.
     *
     * @return array<string, array{owasp: string, iso: string, soc2: string, pci: string, dpa: string}>
     */
    public static function mapping(string $markdown): array
    {
        $start = strpos($markdown, '## Mapping summary');
        if ($start === false) {
            return [];
        }
        $map = [];
        foreach (explode("\n", substr($markdown, $start)) as $line) {
            if (preg_match('/^\| ([A-Z, ]+) \| (.+) \| (.+) \| (.+) \| (.+) \| (.+) \|\s*$/', $line, $c) !== 1 || str_contains($c[1], 'Control group')) {
                continue;
            }
            foreach (array_map('trim', explode(',', $c[1])) as $group) {
                $map[$group] = ['owasp' => trim($c[2]), 'iso' => trim($c[3]), 'soc2' => trim($c[4]), 'pci' => trim($c[5]), 'dpa' => trim($c[6])];
            }
        }

        return $map;
    }
}
