<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Seeders;

use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Seeder;
use Modules\Identity\Contracts\DemoActor;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use RuntimeException;

/**
 * Demo accounts for the staging demo (ADR 038): the people who sell, supervise, run payroll and look on. Each gets a
 * random password that is never shown and must be changed; an administrator resets it to sign in as one. All names
 * are invented and the addresses use the reserved example.com domain. Runs once: existing usernames are kept.
 */
final class IdentityDemoSeeder extends Seeder
{
    /** username => [display name, roles] */
    public const USERS = [
        'demo.hr' => ['Hana Reyes (demo)', ['HR']],
        'demo.payroll' => ['Paolo Santos (demo)', ['PAYROLL_OFFICER']],
        'demo.approver' => ['Alma Cruz (demo)', ['PAYROLL_APPROVER']],
        'demo.supervisor' => ['Sonny Dizon (demo)', ['SUPERVISOR']],
        'demo.cashier1' => ['Carla Lim (demo)', ['CASHIER']],
        'demo.cashier2' => ['Ben Torres (demo)', ['CASHIER']],
        'demo.cashier3' => ['Joy Ramos (demo)', ['CASHIER']],
        'demo.auditor' => ['Andy Uy (demo)', ['AUDITOR']],
    ];

    public function __construct(
        private readonly UserRepository $users,
        private readonly RoleRepository $roles,
        private readonly Hasher $hasher,
    ) {}

    public function run(): void
    {
        if (! app()->environment(DemoActor::ENVIRONMENTS)) {
            throw new RuntimeException('Demo data runs only in local, staging and testing.');
        }
        foreach (self::USERS as $username => [$name, $roles]) {
            if ($this->users->findByUsername($username) !== null) {
                continue;
            }
            $user = $this->users->create($username, $name, $username.'@example.com', $this->hasher->make(bin2hex(random_bytes(24))));
            $this->roles->setRoles($user->id, $roles, null, 'Demo data');
        }
    }
}
