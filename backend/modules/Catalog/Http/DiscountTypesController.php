<?php

declare(strict_types=1);

namespace Modules\Catalog\Http;

use Illuminate\Http\JsonResponse;
use Modules\Catalog\Application\Discounts\DiscountTypes;
use Modules\Catalog\Http\Requests\DiscountTypeRequest;
use Modules\Catalog\Infrastructure\Persistence\DiscountTypeRecord;
use Modules\Shared\Http\Concerns\HandlesETags;

/** Discount types (spec 08 §3.4): a short reference list, returned whole, by code. */
final class DiscountTypesController
{
    use HandlesETags;
    use Responds;

    public function __construct(private readonly DiscountTypes $types, private readonly CatalogPresenter $presenter) {}

    public function index(): JsonResponse
    {
        return self::many(DiscountTypeRecord::query()->orderBy('code')->get()->map(fn (DiscountTypeRecord $t) => $this->presenter->discountType($t))->values()->all());
    }

    public function store(DiscountTypeRequest $request): JsonResponse
    {
        /** @var array{code: string, name: string, kind: string, rate_ppm: int} $input */
        $input = $request->validated();
        $type = $this->types->create($input);

        return self::one($this->presenter->discountType($type), 201, '/api/v1/catalog/discount-types/'.$type->ulid);
    }

    public function show(string $discountType): JsonResponse
    {
        return self::one($this->presenter->discountType($this->types->find($discountType)));
    }

    public function update(DiscountTypeRequest $request, string $discountType): JsonResponse
    {
        $record = $this->types->find($discountType);
        $this->assertIfMatch($request, $this->etag($record->ulid, $record->version));
        /** @var array{name?: string, rate_ppm?: int, requires_reference?: bool, active?: bool} $input */
        $input = $request->validated();

        return self::one($this->presenter->discountType($this->types->update($record, $input)));
    }
}
