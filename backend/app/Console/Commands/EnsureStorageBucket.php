<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Aws\S3\S3Client;
use Illuminate\Console\Command;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;

/** Creates the S3 bucket of a disk on local MinIO (local and CI only; production buckets come from spec 13). */
final class EnsureStorageBucket extends Command
{
    protected $signature = 'storage:ensure-bucket {--disk=s3 : An S3 disk from config/filesystems.php}';

    protected $description = 'Create the storage bucket on local MinIO if it is missing (local and CI only).';

    public function handle(): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('storage:ensure-bucket is for local and CI environments only.');

            return self::FAILURE;
        }

        $disk = (string) $this->option('disk');
        if (config("filesystems.disks.{$disk}.driver") !== 's3') {
            $this->error("The disk \"{$disk}\" is not an S3 disk.");

            return self::FAILURE;
        }

        $adapter = Storage::disk($disk);
        if (! $adapter instanceof AwsS3V3Adapter) {
            $this->error("The disk \"{$disk}\" is not an S3 disk.");

            return self::FAILURE;
        }

        /** @var S3Client $client */
        $client = $adapter->getClient();
        $bucket = (string) config("filesystems.disks.{$disk}.bucket");

        if ($client->doesBucketExistV2($bucket, false)) {
            $this->info("Bucket {$bucket} already exists.");

            return self::SUCCESS;
        }

        $client->createBucket(['Bucket' => $bucket]);
        $client->waitUntil('BucketExists', ['Bucket' => $bucket]);
        $this->info("Created bucket {$bucket}.");

        return self::SUCCESS;
    }
}
