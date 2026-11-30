<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Exceptions;

/** A business rule was broken (HTTP 422 with the rule's stable code). */
final class DomainRuleViolation extends AppException {}
