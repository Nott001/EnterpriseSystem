<?php

declare(strict_types=1);

namespace Modules\Employees\Domain;

/** The input is not a valid government ID of its kind. The message is safe to show and names the format. */
final class InvalidGovernmentId extends \InvalidArgumentException
{
    public function __construct(public readonly GovernmentIdKind $kind)
    {
        parent::__construct($kind->message());
    }
}
