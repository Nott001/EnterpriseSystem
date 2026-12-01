<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Catalog\Database\Seeders\DiscountTypeSeeder;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;
use Tests\Support\SignsIn;

uses(SignsIn::class);

beforeEach(fn () => $this->signInAs(['ADMIN']));

it('seeds the legacy discount types and the disabled statutory one', function (): void {
    $types = collect($this->getJson('/api/v1/catalog/discount-types')->assertOk()->json('data'))->keyBy('code');

    expect($types->keys()->all())->toBe(['EMPLOYEE', 'NONE', 'REGULAR', 'SENIOR', 'SENIOR_PWD_STATUTORY'])
        ->and($types['SENIOR']['rate_ppm'])->toBe(300000)->and($types['EMPLOYEE']['rate_ppm'])->toBe(150000)
        ->and($types['REGULAR']['rate_ppm'])->toBe(100000)->and($types['NONE']['rate_ppm'])->toBe(0)
        ->and($types['SENIOR_PWD_STATUTORY'])->toMatchArray(['kind' => 'statutory_senior_pwd', 'rate_ppm' => 200000, 'requires_reference' => true, 'active' => false]);
});

it('re-runs the seeder without resetting an admin\'s changes', function (): void {
    DB::table('cat_discount_types')->where('code', 'SENIOR')->update(['rate_ppm' => 250000]);

    app(DiscountTypeSeeder::class)->run(app(UlidGenerator::class), app(Clock::class));

    expect(DB::table('cat_discount_types')->count())->toBe(5)
        ->and(DB::table('cat_discount_types')->where('code', 'SENIOR')->value('rate_ppm'))->toBe(250000);
});

it('creates and edits a discount type; code and kind stay fixed', function (): void {
    $type = $this->postJson('/api/v1/catalog/discount-types', ['code' => 'LOYAL', 'name' => 'Loyalty', 'kind' => 'percent_line', 'rate_ppm' => 50000])
        ->assertCreated()->json('data');

    $this->patchJson("/api/v1/catalog/discount-types/{$type['id']}", ['code' => 'X'], ['If-Match' => $type['etag']])->assertStatus(422);
    $this->patchJson("/api/v1/catalog/discount-types/{$type['id']}", ['rate_ppm' => 1000001], ['If-Match' => $type['etag']])->assertStatus(422);
    $this->postJson('/api/v1/catalog/discount-types', ['code' => 'LOYAL', 'name' => 'Again', 'kind' => 'percent_line', 'rate_ppm' => 1])->assertStatus(409);
    expect(DB::table('aud_logs')->where('action', 'discount_type.created')->exists())->toBeTrue();
});
