<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

use Modules\Audit\Contracts\ClassificationRegistry;
use Modules\Audit\Contracts\FieldClassification;

/** Filled by module providers at boot; read on every audit write. */
final class InMemoryClassificationRegistry implements ClassificationRegistry
{
    /** @var array<string, array<string, FieldClassification>> */
    private array $fields = [];

    public function register(string $subjectType, array $fields): void
    {
        foreach ($fields as $field => $classification) {
            if (! $classification instanceof FieldClassification) {
                throw new \InvalidArgumentException("Field {$subjectType}.{$field} must map to a FieldClassification.");
            }
            $this->fields[$subjectType][(string) $field] = $classification;
        }
    }

    public function classify(string $subjectType, string $field): FieldClassification
    {
        return $this->fields[$subjectType][$field] ?? FieldClassification::Internal;
    }
}
