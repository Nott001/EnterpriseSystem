<?php

declare(strict_types=1);

use Tests\Feature\Http\Support\HttpTestDoubles;

beforeEach(function (): void {
    HttpTestDoubles::signIn($this->app);
});

it('rejects a form-encoded body with 415', function (): void {
    $this->call('POST', '/api/v1/_test/strict', [], [], [], [
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        'HTTP_ACCEPT' => 'application/json',
    ], 'name=A')
        ->assertStatus(415)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'UNSUPPORTED_MEDIA_TYPE');
});

it('rejects form parameters without a content type with 415', function (): void {
    $this->post('/api/v1/_test/strict', ['name' => 'A'])
        ->assertStatus(415)
        ->assertJsonPath('code', 'UNSUPPORTED_MEDIA_TYPE');
});

it('accepts multipart/form-data only on an upload route (02 §2)', function (): void {
    config(['api.upload_routes' => ['POST api/v1/_test/strict']]);
    $this->call('POST', '/api/v1/_test/strict', ['name' => 'A'], [], [], ['CONTENT_TYPE' => 'multipart/form-data; boundary=x'])
        ->assertOk();

    config(['api.upload_routes' => []]);
    $this->call('POST', '/api/v1/_test/strict', ['name' => 'A'], [], [], ['CONTENT_TYPE' => 'multipart/form-data; boundary=x'])
        ->assertStatus(415);
});

it('accepts application/json with parameters', function (): void {
    $this->call('POST', '/api/v1/_test/strict', [], [], [], [
        'CONTENT_TYPE' => 'application/json; charset=utf-8',
    ], '{"name":"A"}')
        ->assertOk()
        ->assertJsonPath('data.name', 'A');
});

it('rejects malformed JSON with 400', function (): void {
    $this->call('POST', '/api/v1/_test/strict', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], '{bad json')
        ->assertStatus(400)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'MALFORMED_JSON');
});

it('rejects a JSON scalar body with 400', function (): void {
    $this->call('POST', '/api/v1/_test/strict', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], '"just a string"')
        ->assertStatus(400)
        ->assertJsonPath('code', 'MALFORMED_JSON');
});

it('lets body-less GET requests through without a content type', function (): void {
    $this->get('/api/v1/health')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json; charset=utf-8');
});
