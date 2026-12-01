<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Discounts;

use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Catalog\Application\CatalogAudit;
use Modules\Catalog\Application\CatalogErrors;
use Modules\Catalog\Infrastructure\Persistence\DiscountTypeRecord;
use Modules\Catalog\Infrastructure\Persistence\Versioned;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Discount types (spec 08 §2–3). The code and kind are fixed once created. Rate changes reach terminals only with
 * each profile's next publish, because snapshots carry the rates. Every change is audited (LOG-03).
 */
final readonly class DiscountTypes
{
    public const SUBJECT = 'discount_type';

    public function __construct(
        private TransactionManager $transactions,
        private Versioned $versioned,
        private CatalogAudit $audit,
        private UlidGenerator $ulids,
    ) {}

    /** @param array{code: string, name: string, kind: string, rate_ppm: int, requires_reference?: bool, active?: bool} $input */
    public function create(array $input): DiscountTypeRecord
    {
        return $this->transactions->run(function () use ($input): DiscountTypeRecord {
            $type = new DiscountTypeRecord;
            $type->ulid = $this->ulids->generate()->value;
            $type->code = $input['code'];
            $type->name = trim($input['name']);
            $type->kind = $input['kind'];
            $type->rate_ppm = $input['rate_ppm'];
            $type->requires_reference = $input['requires_reference'] ?? false;
            $type->active = $input['active'] ?? true;
            try {
                $this->versioned->save($type);
            } catch (UniqueConstraintViolationException) {
                throw CatalogErrors::taken('code', 'Another discount type already uses this code.');
            }
            $this->audit->created('discount_type.created', self::SUBJECT, $type->ulid, self::snapshot($type));

            return $type;
        });
    }

    /** @param array{name?: string, rate_ppm?: int, requires_reference?: bool, active?: bool} $input */
    public function update(DiscountTypeRecord $type, array $input): DiscountTypeRecord
    {
        return $this->transactions->run(function () use ($type, $input): DiscountTypeRecord {
            $before = self::snapshot($type);
            if (isset($input['name'])) {
                $type->name = trim($input['name']);
            }
            foreach (['rate_ppm', 'requires_reference', 'active'] as $field) {
                if (array_key_exists($field, $input)) {
                    $type->setAttribute($field, $input[$field]);
                }
            }
            $this->versioned->save($type);
            $this->audit->changed('discount_type.updated', self::SUBJECT, $type->ulid, $before, self::snapshot($type));

            return $type;
        });
    }

    public function find(string $ulid): DiscountTypeRecord
    {
        return DiscountTypeRecord::query()->where('ulid', $ulid)->first() ?? throw new NotFound;
    }

    /** @return array<string, mixed> */
    public static function snapshot(DiscountTypeRecord $type): array
    {
        return [
            'code' => $type->code, 'name' => $type->name, 'kind' => $type->kind, 'rate_ppm' => (int) $type->rate_ppm,
            'requires_reference' => (bool) $type->requires_reference, 'active' => (bool) $type->active,
        ];
    }
}
