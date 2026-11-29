<?php

declare(strict_types=1);

namespace Tests\Support;

final readonly class SchemaViolation implements \Stringable
{
    public function __construct(
        public string $table,
        public string $column,
        public string $rule,
        public string $detail = '',
    ) {}

    public function __toString(): string
    {
        return trim("{$this->table}.{$this->column} {$this->rule} {$this->detail}");
    }
}
