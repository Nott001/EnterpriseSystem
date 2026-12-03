<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Dsars;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Privacy\Application\Bundle\DsarBundleSource;
use Modules\Privacy\Domain\Dsar;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;
use Modules\Reporting\Contracts\BundleExports;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Domain\Clock;

/** POST /privacy/dsars/{id}/export (ADR 037 item 8): the access bundle, for a verified request only. */
final readonly class ExportDsar
{
    public function __construct(
        private DsarStore $store,
        private BundleExports $bundles,
        private AuditLogger $audit,
        private Clock $clock,
    ) {}

    /** @return array{export_id: string, passphrase: string} */
    public function handle(string $ulid, string $actor): array
    {
        $dsar = $this->store->find($ulid);
        if (! Dsar::isVerified((string) $dsar->status) || $dsar->status === 'completed') {
            throw new Conflict('DSAR_NOT_VERIFIED', 'Verify the requester\'s identity before exporting their data.');
        }
        $result = $this->bundles->request(DsarBundleSource::KEY, ['dsar' => $ulid], "DSAR {$ulid}: access");
        $this->store->event((int) $dsar->id, $actor, 'exported', 'Export '.$result['export_id'], $this->clock->now());
        $this->audit->record('privacy.dsar_exported', new AuditSubject('privacy.dsar', $ulid), [], [
            'export' => $result['export_id'], 'categories' => $result['summary']['categories'] ?? [],
        ]);

        return ['export_id' => $result['export_id'], 'passphrase' => $result['passphrase']];
    }
}
