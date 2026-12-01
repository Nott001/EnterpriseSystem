<?php

declare(strict_types=1);

use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\Infrastructure\Auth\SessionStage;
use Tests\Support\SignsIn;

uses(SignsIn::class);

it('is fully signed in only at the complete stage', function (): void {
    expect(app(CurrentUser::class)->isFullySignedIn())->toBeFalse();

    $user = $this->makeUser(['EMPLOYEE']);
    $this->signInPending($user, SessionStage::MfaEnrollment);
    expect(app(CurrentUser::class)->isFullySignedIn())->toBeFalse();

    $this->signInExisting($user);
    expect(app(CurrentUser::class)->isFullySignedIn())->toBeTrue();
});
