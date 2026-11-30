<?php

declare(strict_types=1);

namespace Modules\Privacy\Application;

use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Privacy\Contracts\NoticeAcknowledgments;
use Modules\Settings\Contracts\PrivacyNotices;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Application\TransactionManager;

/** POST /me/privacy-acknowledgment (DATA-02, ADR 026 items 9 and 13). Only the current version can be acknowledged. */
final readonly class AcknowledgePrivacyNotice
{
    public function __construct(
        private PrivacyNotices $notices,
        private NoticeAcknowledgments $acknowledgments,
        private AuditLogger $audit,
        private TransactionManager $tx,
    ) {}

    /**
     * @throws NotFound PRIVACY_NOTICE_NOT_PUBLISHED
     * @throws Conflict PRIVACY_NOTICE_OUTDATED
     */
    public function __invoke(string $userUlid, int $version, ?string $ip): void
    {
        $current = $this->notices->current()
            ?? throw new NotFound('PRIVACY_NOTICE_NOT_PUBLISHED', 'No privacy notice has been published yet.');
        if ($current->version !== $version) {
            throw new Conflict('PRIVACY_NOTICE_OUTDATED', 'A newer privacy notice has been published. Read it and acknowledge again.');
        }

        $this->tx->run(function () use ($userUlid, $version, $ip): void {
            if ($this->acknowledgments->hasAcknowledged($userUlid, $version)) {
                return;
            }
            $this->acknowledgments->record($userUlid, $version, $ip);
            $this->audit->record('privacy.acknowledged', new AuditSubject('privacy_notice'), after: ['version' => $version]);
        });
    }
}
