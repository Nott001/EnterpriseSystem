<?php

declare(strict_types=1);

use Modules\Privacy\Application\Compliance\ControlCatalog;
use Modules\Privacy\Application\Compliance\ControlEvidenceScanner;

// ADR 037 items 28 and 29: the matrix reads the control table, the framework mapping and control:<ID> groups.
it('reads control IDs and the framework mapping from the 03 tables', function (): void {
    $md = "| AUTH-01 | Hash passwords |\n| LOG-02 | Chain the audit |\n\n## Mapping summary\n\n"
        ."| Control group | OWASP | ISO | SOC 2 | PCI | DPA |\n|---|---|---|---|---|---|\n| AUTH, SESS | ASVS V6 | A.5.17 | CC6.1 | Req 8 | Sec. 20 |\n";

    expect(array_keys(ControlCatalog::controls($md)))->toBe(['AUTH-01', 'LOG-02'])
        ->and(ControlCatalog::controls($md)['LOG-02'])->toBe(['text' => 'Chain the audit', 'group' => 'LOG'])
        ->and(ControlCatalog::mapping($md)['SESS']['iso'])->toBe('A.5.17')
        ->and(ControlCatalog::mapping($md))->not->toHaveKey('LOG');
});

it('finds file-level and per-test control groups', function (): void {
    $dir = sys_get_temp_dir().'/controls-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir.'/SampleTest.php', "<?php\n\npest()->group('control:AUTH-01');\n\nit('one', fn () => 1);\n\nit('two', fn () => 1)->group('control:LOG-02');\n");
    file_put_contents($dir.'/OtherTest.php', "<?php\n\nit('untagged', fn () => 1);\n");

    $found = ControlEvidenceScanner::scan([$dir], $dir);
    array_map('unlink', glob($dir.'/*') ?: []);
    rmdir($dir);

    expect($found)->toBe([
        'AUTH-01' => ['`SampleTest.php` (2 tests)'],
        'LOG-02' => ['`SampleTest.php` › two'],
    ]);
});
