<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Security;

use Modules\Shared\Application\Security\BlindIndexer;

final readonly class HmacBlindIndexer implements BlindIndexer
{
    public function __construct(#[\SensitiveParameter] private string $key)
    {
        if (strlen($key) < 32) {
            throw new \RuntimeException('BLIND_INDEX_KEY is missing or shorter than 32 bytes.');
        }
    }

    public function index(string $normalisedValue): string
    {
        return hash_hmac('sha256', $normalisedValue, $this->key);
    }
}
