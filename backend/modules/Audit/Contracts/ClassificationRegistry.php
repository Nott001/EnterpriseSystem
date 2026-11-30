<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

/** Modules register the classification of their subjects' fields, usually in their provider's boot(). */
interface ClassificationRegistry
{
    /**
     * Adds to (or overrides) the classification of a subject type's fields.
     *
     * @param  array<string, FieldClassification>  $fields  Field name => classification.
     */
    public function register(string $subjectType, array $fields): void;

    /** Unregistered fields are Internal. */
    public function classify(string $subjectType, string $field): FieldClassification;
}
