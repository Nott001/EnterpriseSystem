<?php

declare(strict_types=1);

use Modules\Privacy\Application\Registry\PrivacyParticipants;
use Modules\Shared\Application\Privacy\AnonymizationPlan;
use Modules\Shared\Application\Privacy\AnonymizationResult;
use Modules\Shared\Application\Privacy\Anonymizer;
use Modules\Shared\Application\Privacy\DisposalResult;
use Modules\Shared\Application\Privacy\HeldSubjects;
use Modules\Shared\Application\Privacy\InventoryEntry;
use Modules\Shared\Application\Privacy\PersonalDataProvider;
use Modules\Shared\Application\Privacy\PersonalDataSet;
use Modules\Shared\Application\Privacy\RetentionHandler;
use Modules\Shared\Application\Privacy\RetentionRules;
use Modules\Shared\Application\Privacy\SubjectRef;

function registryProvider(string $module): PersonalDataProvider
{
    return new class($module) implements PersonalDataProvider
    {
        public function __construct(private string $module) {}

        public function module(): string
        {
            return $this->module;
        }

        public function collect(SubjectRef $subject): PersonalDataSet
        {
            return new PersonalDataSet;
        }

        public function inventory(): array
        {
            return [new InventoryEntry('t', 'f', 'PI', 'p', 'b', 'employees.master', ['SUPER_ADMIN'])];
        }
    };
}

function registryHandler(string $category): RetentionHandler
{
    return new class($category) implements RetentionHandler
    {
        public function __construct(private string $category) {}

        public function category(): string
        {
            return $this->category;
        }

        public function count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int
        {
            return 0;
        }

        public function dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult
        {
            return DisposalResult::none('delete');
        }
    };
}

function registryAnonymizer(string $module): Anonymizer
{
    return new class($module) implements Anonymizer
    {
        public function __construct(private string $module) {}

        public function module(): string
        {
            return $this->module;
        }

        public function plan(SubjectRef $subject, HeldSubjects $held, RetentionRules $rules): AnonymizationPlan
        {
            return new AnonymizationPlan([]);
        }

        public function apply(SubjectRef $subject, AnonymizationPlan $plan): AnonymizationResult
        {
            return AnonymizationResult::empty();
        }
    };
}

it('collects tagged providers, handlers and anonymizers', function (): void {
    $provider = registryProvider('employees');
    $handler = registryHandler('employees.master');
    $anonymizer = registryAnonymizer('employees');

    $this->app->instance($provider::class, $provider);
    $this->app->instance($handler::class, $handler);
    $this->app->instance($anonymizer::class, $anonymizer);
    $this->app->tag([$provider::class], 'privacy.providers');
    $this->app->tag([$handler::class], 'privacy.retention_handlers');
    $this->app->tag([$anonymizer::class], 'privacy.anonymizers');

    $registry = $this->app->make(PrivacyParticipants::class);

    expect($registry->providers())->toBe([$provider])
        ->and($registry->handlers())->toBe(['employees.master' => $handler])
        ->and($registry->anonymizers())->toBe([$anonymizer]);
});

it('rejects two handlers for one category', function (): void {
    $first = registryHandler('employees.master');
    $second = registryHandler('employees.master');

    $this->app->instance($first::class, $first);
    $this->app->instance($second::class, $second);
    $this->app->tag([$first::class, $second::class], 'privacy.retention_handlers');

    expect(fn () => $this->app->make(PrivacyParticipants::class))
        ->toThrow(LogicException::class, 'employees.master');
});
