<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

/**
 * Lets the staging demo seeders act as a demo account, so POS and payroll data goes through the same services and
 * checks as the API (ADR 038). It works only from the console and only in local, staging and testing; anywhere else
 * it throws. Nothing is persisted: the "session" lives in memory for the seeding process.
 */
interface DemoActor
{
    public const ENVIRONMENTS = ['local', 'staging', 'testing'];

    /** Act as the active account with this username from now on in this process. */
    public function actAs(string $username): void;

    /** Act as nobody. */
    public function clear(): void;

    /**
     * Supervisor credentials for demo voids and refunds (ADR 039): it accepts an active account by username alone,
     * because demo passwords are never known. The same console and environment checks apply.
     */
    public function supervisorCredentials(): SupervisorCredentials;
}
