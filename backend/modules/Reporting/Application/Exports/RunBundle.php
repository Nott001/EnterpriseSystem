<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Reporting\Contracts\BundleExports;
use Modules\Reporting\Contracts\BundleSource;
use Modules\Reporting\Contracts\Events\ExportReady;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\Exceptions\Forbidden;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Encrypted ZIP bundles through the export pipeline (ADR 037 item 8): built in the request, written to the
 * private exports disk as {user}/{ulid}.zip, owner-only, expiring with every export. The passphrase is returned
 * once and never stored, queued or logged.
 */
final readonly class RunBundle implements BundleExports
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';

    public function __construct(
        private Container $container,
        private Exports $exports,
        private CurrentUser $user,
        private AuditLogger $audit,
        private EventBus $events,
        private UlidGenerator $ulids,
        private Clock $clock,
    ) {}

    public function source(string $key): ?BundleSource
    {
        foreach ($this->container->tagged('reporting.bundle_sources') as $source) {
            if ($source instanceof BundleSource && $source->key() === $key) {
                return $source;
            }
        }

        return null;
    }

    public function request(string $key, array $params, string $reason): array
    {
        $identity = $this->user->identity() ?? throw new Unauthenticated;
        $source = $this->source($key) ?? throw new DomainRuleViolation('EXPORT_UNKNOWN_REPORT', 'There is no export of this report.');
        if (array_intersect($source->permissions(), array_values($identity->permissions)) === []) {
            throw new Forbidden;
        }
        ['files' => $files, 'summary' => $summary] = $source->build($params);
        $passphrase = self::passphrase();
        $zip = self::zip($files, $passphrase);
        $ulid = strtoupper((string) Str::ulid());
        $fileKey = "{$identity->ulid}/{$ulid}.zip";
        Storage::disk(RunExport::DISK)->put($fileKey, $zip);

        try {
            DB::transaction(function () use ($ulid, $key, $params, $reason, $identity, $files, $fileKey, $summary): void {
                $now = $this->exports->now();
                DB::table('rpt_exports')->insert([
                    'ulid' => $ulid, 'user_ulid' => $identity->ulid, 'report' => $key, 'format' => 'zip', 'reason' => $reason,
                    'params' => json_encode($params + ['_columns' => [], '_scope' => ['user_ulid' => $identity->ulid]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'status' => 'ready', 'row_count' => count($files), 'file_key' => $fileKey,
                    'expires_at' => $this->exports->later((int) config('reporting.export_ttl_hours')),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $this->audit->record('report.exported', new AuditSubject(RequestExport::SUBJECT, $ulid), [],
                    ['report' => $key, 'format' => 'zip', 'params' => $params, 'file_count' => count($files), 'summary' => $summary], $reason);
            });
        } catch (\Throwable $e) {
            Storage::disk(RunExport::DISK)->delete($fileKey);
            throw $e;
        }
        $this->events->publish(new ExportReady($this->ulids->generate(), $this->clock->now(), $ulid, $identity->ulid, $key, count($files)));

        return ['export_id' => $ulid, 'passphrase' => $passphrase, 'summary' => $summary];
    }

    /** @param array<string, string> $files */
    private static function zip(array $files, string $passphrase): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bundle') ?: throw new \RuntimeException('No temporary file.');
        try {
            $zip = new \ZipArchive;
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Cannot create the bundle.');
            }
            foreach ($files as $name => $contents) {
                $zip->addFromString($name, $contents);
                if (! $zip->setEncryptionName($name, \ZipArchive::EM_AES_256, $passphrase)) {
                    throw new \RuntimeException('Cannot encrypt the bundle.');
                }
            }
            $zip->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    private static function passphrase(): string
    {
        $out = '';
        for ($i = 0; $i < 20; $i++) {
            $out .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $out;
    }
}
