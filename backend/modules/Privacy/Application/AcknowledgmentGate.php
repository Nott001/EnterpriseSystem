<?php

declare(strict_types=1);

namespace Modules\Privacy\Application;

use Illuminate\Contracts\Session\Session;
use Modules\Privacy\Contracts\NoticeAcknowledgments;

/**
 * Whether a user has acknowledged a notice version, remembered in the session after the first yes so the gate costs
 * no query on later requests. The cached value names the user and the version, so a new version or another user
 * misses the cache.
 */
final readonly class AcknowledgmentGate
{
    public const SESSION_KEY = 'privacy.acknowledged';

    public function __construct(private NoticeAcknowledgments $acknowledgments) {}

    public function hasAcknowledged(string $userUlid, int $version, ?Session $session): bool
    {
        $marker = $userUlid.':'.$version;
        if ($session?->get(self::SESSION_KEY) === $marker) {
            return true;
        }
        if (! $this->acknowledgments->hasAcknowledged($userUlid, $version)) {
            return false;
        }
        $this->remember($userUlid, $version, $session);

        return true;
    }

    public function remember(string $userUlid, int $version, ?Session $session): void
    {
        $session?->put(self::SESSION_KEY, $userUlid.':'.$version);
    }
}
