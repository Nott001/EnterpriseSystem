<?php

declare(strict_types=1);

pest()->group('control:VAL-04');

const EXPECTED_SECURITY_HEADERS = [
    'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: https://media.erp.example.test; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; require-trusted-types-for 'script'",
    'Strict-Transport-Security' => 'max-age=31536000; includeSubDomains',
    'X-Content-Type-Options' => 'nosniff',
    'Referrer-Policy' => 'strict-origin-when-cross-origin',
    'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
    'Cross-Origin-Opener-Policy' => 'same-origin',
];

it('sends every security header with the exact value', function (string $header, string $value): void {
    $this->get('/api/v1/health')->assertOk()->assertHeader($header, $value);
})->with(fn (): array => array_map(null, array_keys(EXPECTED_SECURITY_HEADERS), EXPECTED_SECURITY_HEADERS));

it('sends the security headers on error responses outside any route', function (): void {
    $response = $this->get('/api/v1/no-such-thing')->assertNotFound();

    foreach (EXPECTED_SECURITY_HEADERS as $header => $value) {
        $response->assertHeader($header, $value);
    }
});

it('builds the CSP image source from the media CDN setting', function (): void {
    config(['app.media_cdn' => 'cdn.other.example.test']);

    expect($this->get('/api/v1/health')->headers->get('Content-Security-Policy'))
        ->toContain("img-src 'self' data: https://cdn.other.example.test;");
});

it('sends no CORS headers to other origins (same-origin only)', function (): void {
    $this->get('/api/v1/health', ['Origin' => 'https://evil.example.test'])
        ->assertOk()
        ->assertHeaderMissing('Access-Control-Allow-Origin');

    $this->call('OPTIONS', '/api/v1/health', [], [], [], [
        'HTTP_ORIGIN' => 'https://evil.example.test',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ])->assertHeaderMissing('Access-Control-Allow-Origin');
});
