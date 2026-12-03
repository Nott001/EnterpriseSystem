<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Contracts\CatalogReader;
use Modules\Catalog\Tests\Feature\Support\CatalogApi;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Tests\Support\SignsIn;

uses(SignsIn::class, CatalogApi::class);

pest()->group('control:AC-03');

beforeEach(function (): void {
    $this->admin = $this->signInAs(['ADMIN']);
    $this->cashier = $this->linkToEmployee($this->makeUser(['CASHIER'], ['display_name' => 'Cash One']));
    $this->other = $this->linkToEmployee($this->makeUser(['CASHIER'], ['display_name' => 'Cash Two']));
});

it('refuses terminal access to an account that is not linked to an employee (ADR 040 item 3)', function (): void {
    $terminal = $this->terminal();
    $unlinked = $this->makeUser(['CASHIER'], ['display_name' => 'No Employee']);

    $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/users", ['user_ids' => [$unlinked->ulid]])->assertStatus(422);
    expect($this->getJson('/api/v1/catalog/terminals/eligible-users')->json('data.*.display_name'))->not->toContain('No Employee');

    // An assignment made before the account lost its link stops working.
    $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/users", ['user_ids' => [$this->cashier->ulid]])->assertOk();
    $this->cashier->employee_ulid = null;
    $this->cashier->save();
    $reader = app(CatalogReader::class);
    expect($reader->isAssigned($terminal['id'], $this->cashier->ulid))->toBeFalse()
        ->and($reader->terminalsForUser($this->cashier->ulid))->toBe([]);
});

it('creates terminals with unique codes and audits them', function (): void {
    $t01 = $this->terminal(['code' => 'T01', 'name' => 'Front counter', 'location' => 'Ground floor']);

    expect($t01)->toMatchArray(['code' => 'T01', 'active' => true, 'profiles' => [], 'users' => []]);
    $this->postJson('/api/v1/catalog/terminals', ['code' => 'T01', 'name' => 'Again'])->assertStatus(409);
    $this->patchJson("/api/v1/catalog/terminals/{$t01['id']}", ['name' => 'Front'], ['If-Match' => $t01['etag']])->assertOk()->assertJsonPath('data.name', 'Front');
    expect(DB::table('aud_logs')->whereIn('action', ['terminal.created', 'terminal.updated'])->count())->toBe(2);
});

it('assigns profiles with exactly one default and eligible users only', function (): void {
    $terminal = $this->terminal();
    $food = $this->profile(['name' => 'Food']);
    $books = $this->profile(['name' => 'Books']);
    $hr = $this->makeUser(['HR']);

    $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/profiles", ['profiles' => [['profile_id' => $food['id'], 'is_default' => false]]])->assertStatus(422);
    $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/profiles", ['profiles' => [
        ['profile_id' => $food['id'], 'is_default' => true], ['profile_id' => $books['id'], 'is_default' => false],
    ]])->assertOk()->assertJsonPath('data.profiles.0.name', 'Food')->assertJsonPath('data.profiles.0.is_default', true);

    $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/users", ['user_ids' => [$hr->ulid]])->assertStatus(422);
    $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/users", ['user_ids' => [$this->cashier->ulid]])
        ->assertOk()->assertJsonPath('data.users.0.display_name', 'Cash One');

    expect($this->getJson('/api/v1/catalog/terminals/eligible-users')->json('data.*.display_name'))->toBe(['Cash One', 'Cash Two'])
        ->and(DB::table('aud_logs')->whereIn('action', ['terminal.profiles_changed', 'terminal.users_changed'])->count())->toBe(2);
});

it('serves the layout only to assigned cashiers: BOLA (acceptance 5)', function (): void {
    ['profile' => $profile] = $this->publishableProfile();
    $this->publish($profile['id'])->assertCreated();
    $t01 = $this->terminal(['code' => 'T01']);
    $this->putJson("/api/v1/catalog/terminals/{$t01['id']}/profiles", ['profiles' => [['profile_id' => $profile['id'], 'is_default' => true]]])->assertOk();
    $this->putJson("/api/v1/catalog/terminals/{$t01['id']}/users", ['user_ids' => [$this->cashier->ulid]])->assertOk();

    $this->actingAsUser($this->other, $this->admin, fn () => $this->getJson("/api/v1/pos/terminals/{$t01['id']}/layout")
        ->assertForbidden()->assertJsonPath('code', 'TERMINAL_NOT_ASSIGNED'));
    $this->actingAsUser($this->other, $this->admin, fn () => $this->getJson('/api/v1/pos/terminals/01KB0ZZZZZZZZZZZZZZZZZZZZZ/layout')
        ->assertForbidden()->assertJsonPath('code', 'TERMINAL_NOT_ASSIGNED'));
    $this->getJson("/api/v1/pos/terminals/{$t01['id']}/layout")->assertForbidden(); // the admin has no pos.sell

    $this->actingAsUser($this->cashier, $this->admin, fn () => $this->getJson("/api/v1/pos/terminals/{$t01['id']}/layout")->assertOk()
        ->assertJsonPath('data.terminal.code', 'T01')->assertJsonPath('data.profiles.0.version', 1)
        ->assertJsonPath('data.profiles.0.is_default', true)->assertJsonPath('data.profiles.0.snapshot.pages.0.name', 'Meals'));
});

it('keeps draft edits out of the layout and changes the ETag only on publish (acceptance 2)', function (): void {
    ['profile' => $profile, 'page' => $page] = $this->publishableProfile();
    $this->publish($profile['id'])->assertCreated();
    $t02 = $this->terminal(['code' => 'T02']);
    $this->putJson("/api/v1/catalog/terminals/{$t02['id']}/profiles", ['profiles' => [['profile_id' => $profile['id'], 'is_default' => true]]])->assertOk();
    $this->putJson("/api/v1/catalog/terminals/{$t02['id']}/users", ['user_ids' => [$this->cashier->ulid]])->assertOk();
    $url = "/api/v1/pos/terminals/{$t02['id']}/layout";
    $etag = $this->actingAsUser($this->cashier, $this->admin, fn () => $this->getJson($url)->assertOk()->headers->get('ETag'));

    $page = $this->getJson("/api/v1/catalog/profiles/{$profile['id']}/pages")->json('data.0');
    $this->patchJson("/api/v1/catalog/pages/{$page['id']}", ['name' => 'Draft only'], ['If-Match' => $page['etag']])->assertOk();

    $this->actingAsUser($this->cashier, $this->admin, function () use ($url, $etag): void {
        $this->getJson($url, ['If-None-Match' => $etag])->assertStatus(304);
        $this->getJson($url)->assertOk()->assertHeader('ETag', $etag)->assertJsonPath('data.profiles.0.snapshot.pages.0.name', 'Meals');
    });

    $this->publish($profile['id'])->assertCreated();
    $fresh = $this->actingAsUser($this->cashier, $this->admin, fn () => $this->getJson($url, ['If-None-Match' => $etag])->assertOk()
        ->assertJsonPath('data.profiles.0.version', 2)->assertJsonPath('data.profiles.0.snapshot.pages.0.name', 'Draft only'));
    expect($fresh->headers->get('ETag'))->not->toBe($etag);
});

it('leaves unpublished profiles and inactive terminals out of the layout', function (): void {
    $draft = $this->profile();
    $terminal = $this->terminal();
    $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/profiles", ['profiles' => [['profile_id' => $draft['id'], 'is_default' => true]]])->assertOk();
    $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/users", ['user_ids' => [$this->cashier->ulid]])->assertOk();

    $this->actingAsUser($this->cashier, $this->admin, fn () => $this->getJson("/api/v1/pos/terminals/{$terminal['id']}/layout")->assertOk()->assertJsonPath('data.profiles', []));
});

it('prices lines server-side from the published version (CatalogReader)', function (): void {
    ['profile' => $profile, 'product' => $product] = $this->publishableProfile();
    $product = $this->getJson("/api/v1/catalog/products/{$product['id']}")->json('data');
    $sized = $this->putJson("/api/v1/catalog/products/{$product['id']}/modifiers", ['groups' => [['name' => 'Size', 'min_select' => 1, 'max_select' => 1, 'options' => [
        ['name' => 'S', 'price_delta_centavos' => 0], ['name' => 'L', 'price_delta_centavos' => 12000],
    ]]]], ['If-Match' => $product['etag']])->assertOk()->json('data');
    $this->publish($profile['id'])->assertCreated();
    $large = $sized['modifier_groups'][0]['options'][1]['id'];

    $this->patchJson("/api/v1/catalog/products/{$product['id']}", ['base_price_centavos' => 99999], ['If-Match' => $sized['etag']])->assertOk();

    $line = app(CatalogReader::class)->priceLine($profile['id'], 1, $product['id'], [$large]);
    expect($line->unitPriceCentavos)->toBe(9130 + 12000)->and($line->modifiers[0]['name'])->toBe('L')
        ->and(fn () => app(CatalogReader::class)->priceLine($profile['id'], 1, $this->product()['id'], []))->toThrow(DomainRuleViolation::class)
        ->and(app(CatalogReader::class)->discountType($profile['id'], 1, 'SENIOR'))->toBeNull();
});

it('shows the terminals a user can operate on the User Accounts page', function (): void {
    $terminal = $this->terminal(['code' => 'T07', 'name' => 'Kiosk']);
    $this->putJson("/api/v1/catalog/terminals/{$terminal['id']}/users", ['user_ids' => [$this->cashier->ulid]])->assertOk();

    $this->getJson("/api/v1/users/{$this->cashier->ulid}")->assertOk()
        ->assertJsonPath('data.extensions.terminals.title', 'Terminals this user can operate')
        ->assertJsonPath('data.extensions.terminals.data.terminals.0.code', 'T07');
    expect(app(CatalogReader::class)->terminalsForUser($this->cashier->ulid)[0]->name)->toBe('Kiosk');
});
