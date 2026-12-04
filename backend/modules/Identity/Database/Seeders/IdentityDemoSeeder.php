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
 * are invented and the addresses use the reserved example.com domain. Existing accounts keep their password; their
 * roles are set to the ones below again, so a role change (ADR 042) reaches the demo accounts on a re-run.
 */
final class IdentityDemoSeeder extends Seeder
{
    /** username => [display name, roles] */
    public const USERS = [
        'demo.hr' => ['Hana Reyes (demo)', ['HR']],
        'demo.payroll' => ['Paolo Santos (demo)', ['ACCOUNTING']],
        'demo.approver' => ['Alma Cruz (demo)', ['ACCOUNTING']],
        'demo.supervisor' => ['Sonny Dizon (demo)', ['ADMIN']],
        'demo.cashier1' => ['Carla Lim (demo)', ['CASHIER']],
        'demo.cashier2' => ['Ben Torres (demo)', ['CASHIER']],
        'demo.cashier3' => ['Joy Ramos (demo)', ['CASHIER']],
        'demo.auditor' => ['Andy Uy (demo)', ['ADMIN']],
        // ADR 039: the café and mini-mart, privacy, IT and a second administrator (all administrators since ADR 042).
        'demo.supervisor2' => ['Rina Bautista (demo)', ['ADMIN']],
        'demo.cashier4' => ['Leo Navarro (demo)', ['CASHIER']],
        'demo.cashier5' => ['Mika Santos (demo)', ['CASHIER']],
        'demo.dpo' => ['Dana Ocampo (demo)', ['ADMIN']],
        'demo.itadmin' => ['Ivan Tan (demo)', ['ADMIN']],
        'demo.admin' => ['Ada Villanueva (demo)', ['ADMIN']],
        'demo.payroll2' => ['Pia Mercado (demo)', ['ACCOUNTING']],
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
            $existing = $this->users->findByUsername($username);
            if ($existing !== null) {
                $this->roles->setRoles($existing->id, $roles, null, 'Demo data');

                continue;
            }
            $user = $this->users->create($username, $name, $username.'@example.com', $this->hasher->make(bin2hex(random_bytes(24))));
            $this->roles->setRoles($user->id, $roles, null, 'Demo data');
        }
    }
}
