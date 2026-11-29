<?php

declare(strict_types=1);

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

it('returns only status and version on /health', function (): void {
    $response = $this->get('/api/v1/health');

    $response->assertOk()->assertExactJson(['status' => 'ok', 'version' => config('app.version')]);
    expect($response->getContent())->toBe('{"status":"ok","version":"'.config('app.version').'"}');
});

it('hides /health/ready from other IPs with 404', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
        ->getJson('/api/v1/health/ready')
        ->assertNotFound()
        ->assertJsonPath('code', 'NOT_FOUND');
});

it('does not trust a forwarded-for header to reach /health/ready', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
        ->getJson('/api/v1/health/ready', ['X-Forwarded-For' => '127.0.0.1'])
        ->assertNotFound();
});

it('reports ready from localhost when every service is up', function (): void {
    Storage::fake('s3');

    $this->getJson('/api/v1/health/ready')
        ->assertOk()
        ->assertExactJson(['status' => 'ok', 'checks' => ['db' => 'ok', 'storage' => 'ok', 'queue' => 'ok']]);
});

it('allows the configured monitoring IPs', function (): void {
    Storage::fake('s3');
    config(['health.monitor_ips' => ['10.0.0.9']]);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->getJson('/api/v1/health/ready')->assertOk();
});

it('answers 503 NOT_READY naming storage when the S3 disk fails', function (): void {
    config(['logging.default' => 'null']);
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->andThrow(new RuntimeException('connection refused to minio:9000'));
    Storage::set('s3', $disk);

    $response = $this->getJson('/api/v1/health/ready');

    $response->assertStatus(503)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'NOT_READY')
        ->assertJsonPath('detail', 'These checks failed: storage.');
    expect((string) $response->getContent())->not->toContain('minio');
});
