<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Widgets;

use Illuminate\Contracts\Config\Repository as Config;
use Modules\Audit\Contracts\ChainStatus;
use Modules\Reporting\Application\FailedJobs;
use Modules\Reporting\Contracts\DashboardWidget;

/** System health for settings readers (spec 06 §2): version, the last audit chain check and failed jobs. */
final readonly class SystemWidget implements DashboardWidget
{
    public function __construct(private ChainStatus $chain, private FailedJobs $failedJobs, private Config $config) {}

    public function key(): string
    {
        return 'system';
    }

    public function permission(): string
    {
        return 'settings.read';
    }

    public function data(string $userUlid): array
    {
        $last = $this->chain->lastVerification();
        $version = $this->config->get('app.version');

        return [
            'app_version' => is_string($version) ? $version : '',
            'audit_last_verified' => $last === null ? null : [
                'at' => $last->at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
                'valid' => $last->valid,
                'checked' => $last->checked,
            ],
            'failed_jobs' => $this->failedJobs->count(),
        ];
    }
}
