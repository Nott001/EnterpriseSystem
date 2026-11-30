<?php

declare(strict_types=1);

namespace Modules\Reporting\Infrastructure;

use Illuminate\Database\ConnectionResolverInterface;
use Modules\Reporting\Application\FailedJobs;

final readonly class DatabaseFailedJobs implements FailedJobs
{
    public function __construct(private ConnectionResolverInterface $db) {}

    public function count(): int
    {
        return $this->db->connection()->table('failed_jobs')->count();
    }
}
