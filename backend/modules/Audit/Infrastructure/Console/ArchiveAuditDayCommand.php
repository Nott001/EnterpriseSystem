<?php

declare(strict_types=1);

namespace Modules\Audit\Infrastructure\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Audit\Application\ArchiveAuditDay;

/** Copies one day of the audit trail to the backups bucket (LOG-02). A failure raises a security alert (LOG-05). */
final class ArchiveAuditDayCommand extends Command
{
    public const ALERT = 'AUDIT_EXPORT_FAILED';

    protected $signature = 'audit:export {--date= : A finished UTC day, YYYY-MM-DD (default: yesterday)}';

    protected $description = 'Export one day of the audit log to the backups bucket.';

    public function handle(ArchiveAuditDay $archive): int
    {
        $date = $this->option('date');

        try {
            $rows = $archive(is_string($date) ? $date : null);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (\Throwable $e) {
            Log::alert('Security alert '.self::ALERT, ['security_alert' => self::ALERT, 'exception' => $e]);
            $this->error('The audit export failed; see the log.');

            return self::FAILURE;
        }

        $this->info("Exported {$rows} audit rows.");

        return self::SUCCESS;
    }
}
