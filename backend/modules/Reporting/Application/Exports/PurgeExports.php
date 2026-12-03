<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Deletes export files and rows older than the TTL (24 h; spec 11 §4, 01b §8, ADR 035 item 13). Runs hourly. */
final readonly class PurgeExports
{
    public function __construct(private Exports $exports) {}

    /** @return int Exports purged. */
    public function __invoke(): int
    {
        $now = $this->exports->now();
        $cutoff = $this->exports->later(-(int) config('reporting.export_ttl_hours'));
        $purged = 0;
        DB::table('rpt_exports')->where(fn ($q) => $q->where('expires_at', '<=', $now)->orWhere('created_at', '<=', $cutoff))
            ->orderBy('id')->chunkById(200, function ($rows) use (&$purged): void {
                foreach ($rows as $row) {
                    if ($row->file_key !== null) {
                        Storage::disk(RunExport::DISK)->delete((string) $row->file_key);
                    }
                    DB::table('rpt_exports')->where('id', $row->id)->delete();
                    $purged++;
                }
            });

        return $purged;
    }
}
