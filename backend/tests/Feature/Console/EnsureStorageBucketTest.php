<?php

declare(strict_types=1);

it('refuses to run in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('storage:ensure-bucket')
        ->expectsOutputToContain('local and CI environments only')
        ->assertFailed();
});

it('refuses a disk that is not an S3 disk', function (): void {
    config(['filesystems.disks.memory' => ['driver' => 'local', 'root' => sys_get_temp_dir()]]);

    $this->artisan('storage:ensure-bucket', ['--disk' => 'memory'])
        ->expectsOutputToContain('is not an S3 disk')
        ->assertFailed();
});
