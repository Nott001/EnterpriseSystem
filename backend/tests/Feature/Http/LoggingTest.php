<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

pest()->group('control:LOG-04');

function readJsonLog(string $path): array
{
    $lines = array_values(array_filter(explode("\n", (string) file_get_contents($path))));

    return array_map(fn (string $l): array => json_decode($l, true, 512, JSON_THROW_ON_ERROR), $lines);
}

beforeEach(function (): void {
    $this->logPath = storage_path('framework/testing-json-'.bin2hex(random_bytes(4)).'.log');
    config(['logging.channels.json.handler_with.stream' => $this->logPath]);
    Log::forgetChannel('json');
});

afterEach(function (): void {
    @unlink($this->logPath);
});

it('uses the json channel by default', function (): void {
    expect(config('logging.default'))->toBe('json');
});

it('writes JSON with the trace id and redacts secrets and card-like digit runs', function (): void {
    $request = Request::create('/api/v1/health');
    $request->attributes->set('trace_id', '01JD5Z8Q3N4M6P7R8S9T0V1W2X');
    app()->instance('request', $request);

    Log::channel('json')->info('Payment noted for card 4111111111111111', [
        'password' => 'hunter2-hunter2',
        'card' => '4111111111111111',
        'nested' => ['api_token' => 'abc', 'Authorization' => 'Bearer x', 'tin_enc' => 'cipher', 'note' => 'ref 4111111111111111 ok'],
        'amount_centavos' => 123450,
        'pan_int' => 4111111111111111,
    ]);

    $records = readJsonLog($this->logPath);
    expect($records)->toHaveCount(1);
    $r = $records[0];
    $raw = (string) file_get_contents($this->logPath);

    expect($r['context']['trace_id'])->toBe('01JD5Z8Q3N4M6P7R8S9T0V1W2X')
        ->and($r['context']['password'])->toBe('[REDACTED]')
        ->and($r['context']['card'])->toBe('[REDACTED-DIGITS]')
        ->and($r['context']['nested']['api_token'])->toBe('[REDACTED]')
        ->and($r['context']['nested']['Authorization'])->toBe('[REDACTED]')
        ->and($r['context']['nested']['tin_enc'])->toBe('[REDACTED]')
        ->and($r['context']['nested']['note'])->toBe('ref [REDACTED-DIGITS] ok')
        ->and($r['context']['amount_centavos'])->toBe(123450)
        ->and($r['context']['pan_int'])->toBe('[REDACTED-DIGITS]')
        ->and($r['message'])->toBe('Payment noted for card [REDACTED-DIGITS]')
        ->and($raw)->not->toContain('hunter2')
        ->and($raw)->not->toContain('4111111111111111');
});

it('keeps digit runs shorter than 13 digits', function (): void {
    Log::channel('json')->info('Order 123456789012 placed', ['phone' => '091712345678']);

    $r = readJsonLog($this->logPath)[0];

    expect($r['message'])->toBe('Order 123456789012 placed')
        ->and($r['context']['phone'])->toBe('091712345678');
});

it('redacts secrets inside logged exceptions', function (): void {
    Log::channel('json')->error('failed', ['exception' => new RuntimeException('card 4111111111111111 declined')]);

    $raw = (string) file_get_contents($this->logPath);
    $r = readJsonLog($this->logPath)[0];

    expect($raw)->not->toContain('4111111111111111')
        ->and($r['context']['exception']['class'])->toBe('RuntimeException')
        ->and($r['context']['exception']['message'])->toBe('card [REDACTED-DIGITS] declined');
});

it('adds the trace id assigned by the middleware to logs written during a request', function (): void {
    config(['logging.default' => 'json']);
    Route::middleware('api.v1')->get('/api/v1/_log-probe', function () {
        Log::info('probe');

        return response()->json(['ok' => true]);
    });

    $traceId = $this->get('/api/v1/_log-probe')->headers->get('X-Trace-Id');

    $probe = collect(readJsonLog($this->logPath))->firstWhere('message', 'probe');
    expect($probe['context']['trace_id'])->toBe($traceId);
});

it('keeps bound values and quoted literals of a failed query out of the log (LOG-04)', function (): void {
    $pdo = new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'ana@example.test' for key 't.email'");
    $e = new QueryException('mysql', 'insert into t (email) values (?)', ['ana@example.test'], $pdo);

    Log::channel('json')->error($e->getMessage(), ['exception' => $e]);

    $raw = (string) file_get_contents($this->logPath);
    $r = readJsonLog($this->logPath)[0];

    expect($raw)->not->toContain('ana@example.test')
        ->and($r['message'])->toContain('insert into t (email) values (?)')
        ->and($r['message'])->toContain('1062')
        ->and($r['context']['exception']['message'])->toContain('values (?)');
});
