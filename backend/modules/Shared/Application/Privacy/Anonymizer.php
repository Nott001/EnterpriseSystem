<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

/** Plans and applies erasure for the data one module owns. */
interface Anonymizer
{
    public function module(): string;

    public function plan(SubjectRef $subject, HeldSubjects $held, RetentionRules $rules): AnonymizationPlan;

    public function apply(SubjectRef $subject, AnonymizationPlan $plan): AnonymizationResult;
}
