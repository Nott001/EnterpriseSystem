<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure\Auth;

use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Session\Session;
use Modules\Identity\Contracts\DemoActor;
use Modules\Identity\Contracts\SupervisorCredentials;
use Modules\Identity\Contracts\VerifiedSupervisor;
use Modules\Identity\Infrastructure\Persistence\RoleRepository;
use Modules\Identity\Infrastructure\Persistence\UserRepository;
use RuntimeException;

/** See DemoActor. The guard and an in-memory session stand in for a completed sign-in. */
final readonly class ConsoleDemoActor implements DemoActor
{
    public function __construct(
        private AuthFactory $auth,
        private Container $container,
        private UserRepository $users,
    ) {}

    public function actAs(string $username): void
    {
        $this->assertAllowed();
        $user = $this->users->findByUsername($username);
        if ($user === null || ! $user->isActive()) {
            throw new RuntimeException("No active demo account {$username}.");
        }
        $this->auth->guard('web')->setUser($user);
        $session = $this->session();
        $session->flush();
        $session->put(SessionKeys::STAGE, SessionStage::Complete->value);
        $this->container->make(SessionCurrentUser::class)->refresh();
    }

    public function clear(): void
    {
        $this->assertAllowed();
        $this->auth->guard('web')->forgetUser();
        $this->session()->flush();
        $this->container->make(SessionCurrentUser::class)->refresh();
    }

    public function supervisorCredentials(): SupervisorCredentials
    {
        $this->assertAllowed();
        $users = $this->users;
        $roles = $this->container->make(RoleRepository::class);

        return new class($users, $roles) implements SupervisorCredentials
        {
            public function __construct(private UserRepository $users, private RoleRepository $roles) {}

            public function verify(string $username, #[\SensitiveParameter] string $password, #[\SensitiveParameter] ?string $code, ?string $ip): ?VerifiedSupervisor
            {
                $user = $this->users->findByUsername($username);

                return $user === null || ! $user->isActive() ? null : new VerifiedSupervisor($user->ulid, $user->display_name, $this->roles->permissionsOf($user->id));
            }
        };
    }

    private function assertAllowed(): void
    {
        $app = $this->container->make('app');
        if (! $app->runningInConsole() || ! $app->environment(self::ENVIRONMENTS)) {
            throw new RuntimeException('The demo actor runs only from the console in local, staging and testing.');
        }
    }

    private function session(): Session
    {
        // A console process has no request session; an in-memory store is enough and is never saved.
        if (! $this->container->bound('session.store') || ! $this->container->resolved('session.store')) {
            $this->container->make('config')->set('session.driver', 'array');
        }

        /** @var Session */
        return $this->container->make('session.store');
    }
}
