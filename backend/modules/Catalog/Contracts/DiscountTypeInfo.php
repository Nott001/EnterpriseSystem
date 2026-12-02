<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

final readonly class DiscountTypeInfo
{
    public function __construct(
        public string $id,
        public string $code,
        public string $name,
        public string $kind,
        public int $ratePpm,
        public bool $requiresReference,
        public bool $active = true,
    ) {}
}
