<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Attributes\FailOnUnknownFields;
use Illuminate\Routing\Redirector;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Http\StrictFormRequest;
use Tests\Feature\Http\Support\HttpTestDoubles;

pest()->group('control:VAL-01');

beforeEach(function (): void {
    HttpTestDoubles::signIn($this->app);
});

it('rejects an unknown top-level field with 422', function (): void {
    $this->postJson('/api/v1/_test/strict', ['name' => 'A', 'role' => 'admin'])
        ->assertStatus(422)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonPath('detail', '1 field needs attention.')
        ->assertJsonPath('errors.role', ['This field is not allowed.']);
});

it('rejects an unknown nested field with its dotted key', function (): void {
    $response = $this->postJson('/api/v1/_test/strict', ['name' => 'A', 'items' => [['qty' => 2, 'price' => 1]]]);

    $response->assertStatus(422);
    expect($response->json('errors'))->toBe(['items.0.price' => ['This field is not allowed.']]);
});

it('accepts a request with only known fields', function (): void {
    $this->postJson('/api/v1/_test/strict', ['name' => 'A', 'items' => [['qty' => 2]]])
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json; charset=utf-8')
        ->assertExactJson(['data' => ['name' => 'A', 'items' => [['qty' => 2]]]]);
});

it('reports unknown fields together with rule failures', function (): void {
    $response = $this->postJson('/api/v1/_test/strict', ['items' => [['qty' => 0]], 'extra' => true]);

    $response->assertStatus(422)->assertJsonPath('detail', '3 fields need attention.');
    expect(array_keys($response->json('errors')))->toEqualCanonicalizing(['name', 'items.0.qty', 'extra']);
});

it('rejects unknown query parameters too', function (): void {
    $this->postJson('/api/v1/_test/strict?debug=1', ['name' => 'A'])
        ->assertStatus(422)
        ->assertJsonPath('errors.debug', ['This field is not allowed.']);
});

it('cannot be switched off by a subclass attribute', function (): void {
    $request = new #[FailOnUnknownFields(false)] class extends StrictFormRequest
    {
        /** @return array<string, string> */
        public function rules(): array
        {
            return ['name' => 'required|string'];
        }
    };
    $request->setContainer($this->app)->setRedirector($this->app->make(Redirector::class));
    $request->merge(['name' => 'A', 'role' => 'admin']);

    expect(fn () => $request->validateResolved())->toThrow(ValidationException::class);
});
