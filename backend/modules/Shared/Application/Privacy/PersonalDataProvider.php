<?php

declare(strict_types=1);

namespace Modules\Shared\Application\Privacy;

/** A module's answer to "what do you hold about this person?". */
interface PersonalDataProvider
{
    public function module(): string;

    public function collect(SubjectRef $subject): PersonalDataSet;

    /** @return list<InventoryEntry> */
    public function inventory(): array;
}
