<?php

declare(strict_types=1);

namespace Modules\Identity\Tests\Feature\Users\Support;

use Modules\Identity\Application\Users\SendsPasswordResetLink;
use Modules\Identity\Infrastructure\Persistence\UserRecord;

/** Stands in for the real reset mail (Task 4) and remembers whom it was sent to. */
final class RecordingPasswordResetLinks implements SendsPasswordResetLink
{
    /** @var list<string> user ULIDs */
    public array $sentTo = [];

    public static function install(): self
    {
        $fake = new self;
        app()->instance(SendsPasswordResetLink::class, $fake);

        return $fake;
    }

    public function send(UserRecord $user): void
    {
        $this->sentTo[] = $user->ulid;
    }
}
