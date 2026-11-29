<?php

declare(strict_types=1);

namespace App\Http\Controllers\Testing;

use App\Http\Requests\Testing\StrictSampleRequest;
use Illuminate\Http\JsonResponse;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** Testing-only endpoints (routes/testing.php, loaded only in the testing environment). */
final class PlatformTestController
{
    public function strict(StrictSampleRequest $request): JsonResponse
    {
        return new JsonResponse(['data' => $request->validated()]);
    }

    public function domainError(): never
    {
        throw new DomainRuleViolation('SAMPLE_RULE', 'Sample rule broken.');
    }

    public function boom(): never
    {
        throw new \RuntimeException('secret internals');
    }
}
