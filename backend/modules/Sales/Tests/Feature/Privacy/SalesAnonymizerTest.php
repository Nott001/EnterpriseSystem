<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use Modules\Sales\Privacy\SalesAnonymizer;
use Modules\Shared\Application\Privacy\AnonymizationPlanEntry;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\FrozenClock;

beforeEach(function (): void {
    $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-03T00:00:00Z')));
    $this->user = app(UserRepository::class)->create(
        username: 'cashier.one', displayName: 'Cashier One', email: null,
        passwordHash: Hash::make('correct horse battery staple'),
    );
    $this->subject = new SubjectRef(userUlid: $this->user->ulid);
    $this->anonymizer = app(SalesAnonymizer::class);
    $this->rules = app(RetentionRules::class);
});

function insertSaleWithDiscountReference(string $userUlid, string $completedAt): int
{
    $shiftId = DB::table('pos_shifts')->insertGetId([
        'ulid' => (string) Str::ulid(), 'terminal_ulid' => (string) Str::ulid(),
        'terminal_code' => 'T1', 'cashier_user_ulid' => $userUlid, 'status' => 'open',
        'opened_at' => $completedAt, 'opening_float_centavos' => 0, 'version' => 1,
    ]);
    $saleId = DB::table('pos_sales')->insertGetId([
        'ulid' => (string) Str::ulid(), 'receipt_no' => 'T1-'.uniqid(),
        'terminal_ulid' => (string) Str::ulid(), 'terminal_code' => 'T1', 'shift_id' => $shiftId,
        'cashier_user_ulid' => $userUlid, 'cashier_name' => 'Cashier One',
        'profile_ulid' => (string) Str::ulid(), 'profile_name' => 'Default', 'profile_version' => 1,
        'tax_mode' => 'none', 'vat_ppm' => 0, 'total_qty' => 1, 'gross_total_centavos' => 10000,
        'discount_total_centavos' => 2000, 'amount_due_centavos' => 8000, 'vatable_sales_centavos' => 0,
        'vat_amount_centavos' => 0, 'vat_exempt_sales_centavos' => 10000, 'paid_total_centavos' => 8000,
        'change_centavos' => 0, 'status' => 'completed', 'completed_at' => $completedAt,
    ]);
    DB::table('pos_sale_lines')->insert([
        'sale_id' => $saleId, 'line_no' => 1, 'product_ulid' => (string) Str::ulid(),
        'sku' => 'SKU1', 'name' => 'Item', 'unit_price_centavos' => 10000, 'qty' => 1,
        'line_gross_centavos' => 10000, 'discount_code' => 'SCPWD', 'discount_kind' => 'statutory_senior_pwd',
        'discount_rate_ppm' => 200000, 'discount_centavos' => 2000, 'line_net_centavos' => 8000,
        'vat_exempt' => 1, 'discount_reference_enc' => Crypt::encryptString('SC-123456'), 'refunded_qty' => 0,
    ]);

    return $saleId;
}

it('blocks discount references while sales retention runs', function (): void {
    insertSaleWithDiscountReference($this->user->ulid, '2026-01-15 10:00:00');

    $plan = $this->anonymizer->plan($this->subject, HeldSubjects::none(), $this->rules);

    expect($plan->entries[0]->outcome)->toBe(AnonymizationPlanEntry::BLOCK)
        ->and($this->anonymizer->apply($this->subject, $plan)->total())->toBe(0)
        ->and(DB::table('pos_sale_lines')->value('discount_reference_enc'))->not->toBeNull();
});

it('nulls discount references only after retention', function (): void {
    $saleId = insertSaleWithDiscountReference($this->user->ulid, '2010-01-15 10:00:00');

    $plan = $this->anonymizer->plan($this->subject, HeldSubjects::none(), $this->rules);
    expect($plan->entries[0]->outcome)->toBe(AnonymizationPlanEntry::ERASE);

    expect($this->anonymizer->apply($this->subject, $plan)->total())->toBe(1);
    expect(DB::table('pos_sale_lines')->where('sale_id', $saleId)->value('discount_reference_enc'))->toBeNull()
        ->and(DB::table('pos_sales')->where('id', $saleId)->value('cashier_name'))->toBe('Cashier One');

    expect($this->anonymizer->apply($this->subject, $plan)->total())->toBe(0);
});

it('returns held and changes nothing under a legal hold', function (): void {
    $saleId = insertSaleWithDiscountReference($this->user->ulid, '2010-01-15 10:00:00');
    $held = new HeldSubjects(['user' => [$this->user->ulid]]);
    $before = DB::table('pos_sale_lines')->where('sale_id', $saleId)->first();

    $plan = $this->anonymizer->plan($this->subject, $held, $this->rules);

    expect($plan->held())->toBeTrue()
        ->and($this->anonymizer->apply($this->subject, $plan)->total())->toBe(0)
        ->and(DB::table('pos_sale_lines')->where('sale_id', $saleId)->first())->toEqual($before);
});
