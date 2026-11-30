<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Auth;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Hashing\Hasher;

/**
 * An Argon2id hash of a random value, made with the current hashing parameters. Checking a typed password
 * against it when the username is unknown makes the response take as long as a real check (AUTH-03).
 */
final readonly class DummyPasswordHash
{
    public function __construct(private Hasher $hasher, private Cache $cache) {}

    public function value(): string
    {
        $key = 'identity.dummy_hash.'.hash('sha256', (string) json_encode(config('hashing')));
        $cached = $this->cache->get($key);
        if (is_string($cached) && str_starts_with($cached, '$argon2id$')) {
            return $cached;
        }
        $hash = $this->hasher->make(bin2hex(random_bytes(32)));
        $this->cache->forever($key, $hash);

        return $hash;
    }
}
