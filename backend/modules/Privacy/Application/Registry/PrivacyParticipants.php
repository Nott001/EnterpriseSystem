<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Registry;

use LogicException;
use Modules\Shared\Application\Privacy\Anonymizer;
use Modules\Shared\Application\Privacy\PersonalDataProvider;
use Modules\Shared\Application\Privacy\RetentionHandler;

/** Every module's privacy participants, collected from the container tags. */
final class PrivacyParticipants
{
    /** @var list<PersonalDataProvider> */
    private array $providers = [];

    /** @var array<string, RetentionHandler> */
    private array $handlers = [];

    /** @var list<Anonymizer> */
    private array $anonymizers = [];

    /**
     * @param  iterable<PersonalDataProvider>  $providers
     * @param  iterable<RetentionHandler>  $handlers
     * @param  iterable<Anonymizer>  $anonymizers
     */
    public function __construct(iterable $providers = [], iterable $handlers = [], iterable $anonymizers = [])
    {
        foreach ($providers as $provider) {
            $this->providers[] = $provider;
        }

        foreach ($handlers as $handler) {
            $category = $handler->category();

            if (isset($this->handlers[$category])) {
                throw new LogicException("Two retention handlers own the category {$category}.");
            }

            $this->handlers[$category] = $handler;
        }

        foreach ($anonymizers as $anonymizer) {
            $this->anonymizers[] = $anonymizer;
        }
    }

    /** @return list<PersonalDataProvider> */
    public function providers(): array
    {
        return $this->providers;
    }

    /** @return array<string, RetentionHandler> */
    public function handlers(): array
    {
        return $this->handlers;
    }

    /** @return list<Anonymizer> */
    public function anonymizers(): array
    {
        return $this->anonymizers;
    }
}
