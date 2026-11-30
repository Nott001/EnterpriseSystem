<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Account;

use Modules\Identity\Application\Users\UserChangeRecorder;
use Modules\Identity\Http\UserPresenter;
use Modules\Identity\Infrastructure\Persistence\SessionRepository;
use Modules\Identity\Infrastructure\Persistence\UserRecord;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/** SESS-04 / ADR 021: the user's own sessions by public ID (sha256 of the session ID). */
final readonly class MySessions
{
    public function __construct(
        private SessionRepository $sessions,
        private TransactionManager $transactions,
        private UserChangeRecorder $recorder,
    ) {}

    /** @return list<array{id: string, ip: string|null, user_agent: string|null, last_active_at: string|null, current: bool}> */
    public function list(UserRecord $user, string $currentSessionId): array
    {
        $current = SessionRepository::publicId($currentSessionId);

        return array_map(fn ($s) => [
            'id' => $s->publicId,
            'ip' => $s->ip,
            'user_agent' => $s->userAgent,
            'last_active_at' => UserPresenter::time((new \DateTimeImmutable)->setTimestamp($s->lastActivity)),
            'current' => hash_equals($current, $s->publicId),
        ], $this->sessions->listForUser($user->id));
    }

    public function revoke(UserRecord $user, string $publicId, string $currentSessionId): void
    {
        if (hash_equals(SessionRepository::publicId($currentSessionId), $publicId)) {
            throw new DomainRuleViolation('VALIDATION', 'To end this session, sign out instead.', [
                'errors' => ['id' => ['To end this session, sign out instead.']],
            ]);
        }
        $this->transactions->run(function () use ($user, $publicId): void {
            if (preg_match('/^[0-9a-f]{64}$/', $publicId) !== 1 || ! $this->sessions->deleteByPublicId($user->id, $publicId)) {
                throw new NotFound;
            }
            $this->recorder->audit('session.revoked', $user);
        });
    }
}
