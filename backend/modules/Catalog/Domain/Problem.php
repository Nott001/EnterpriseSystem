<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain;

/** One publish or validation problem: where (a JSON-ish path into the draft) and what, plus an optional stable code. */
final readonly class Problem
{
    public function __construct(
        public string $path,
        public string $message,
        public ?string $code = null,
    ) {}

    /** @return array{path: string, message: string, code?: string} */
    public function toArray(): array
    {
        return ['path' => $this->path, 'message' => $this->message] + ($this->code === null ? [] : ['code' => $this->code]);
    }
}
