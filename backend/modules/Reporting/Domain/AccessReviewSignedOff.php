<?php

declare(strict_types=1);

namespace Modules\Reporting\Domain;

/** A write to a signed-off access review (ADR 035 item 18). The application layer answers 409 ACCESS_REVIEW_SIGNED_OFF. */
final class AccessReviewSignedOff extends \DomainException
{
    public function __construct()
    {
        parent::__construct('This access review is signed off and can no longer change.');
    }
}
