<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Bundle;

use Modules\Privacy\Application\Dsars\SubjectResolver;
use Modules\Privacy\Application\Registry\PrivacyParticipants;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;
use Modules\Reporting\Contracts\BundleSource;
use Modules\Shared\Application\Csv\CsvCell;

/**
 * The DSAR access bundle (spec 12 §2.1, ADR 037 items 8 and 9): manifest.json, one JSON per module and one CSV
 * per dataset, from every PersonalDataProvider. Each provider returns only the subject's own data.
 */
final readonly class DsarBundleSource implements BundleSource
{
    public const KEY = 'privacy.dsar';

    public function __construct(
        private DsarStore $store,
        private SubjectResolver $subjects,
        private PrivacyParticipants $participants,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function permissions(): array
    {
        return ['privacy.manage'];
    }

    public function build(array $params): array
    {
        $dsar = $this->store->find((string) ($params['dsar'] ?? ''));
        $subject = $this->subjects->resolve($dsar->subject_employee_ulid, $dsar->subject_user_ulid);
        $files = [];
        $categories = [];
        foreach ($this->participants->providers() as $provider) {
            $module = $provider->module();
            $set = $provider->collect($subject);
            $files["{$module}.json"] = (string) json_encode($set->json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $counts = [];
            foreach ($set->datasets as $dataset => $rows) {
                $files["{$module}-{$dataset}.csv"] = self::csv($rows);
                $counts[$dataset] = count($rows);
            }
            $categories[$module] = $counts;
        }
        ksort($files);
        $manifest = [
            'dsar_id' => $dsar->ulid,
            'generated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'categories' => $categories,
            'notes' => [
                'This bundle holds the personal data the system keeps about the data subject, one file per module.',
                'Other people appear by role only.',
                'Customer discount references are not linked to any person in this system.',
            ],
        ];

        return [
            'files' => ['manifest.json' => (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)] + $files,
            'summary' => ['dsar' => $dsar->ulid, 'categories' => $categories],
        ];
    }

    /** @param list<array<string, string|int|null>> $rows */
    private static function csv(array $rows): string
    {
        $out = fopen('php://temp', 'w+b') ?: throw new \RuntimeException('No temporary stream.');
        $columns = [];
        foreach ($rows as $row) {
            $columns = array_values(array_unique([...$columns, ...array_keys($row)]));
        }
        fputcsv($out, $columns, eol: "\r\n", escape: '');
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn (string $c) => CsvCell::guard((string) ($row[$c] ?? '')), $columns), eol: "\r\n", escape: '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }
}
