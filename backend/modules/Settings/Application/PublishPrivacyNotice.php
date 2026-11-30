<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

use Modules\Settings\Contracts\PrivacyNotice;
use Modules\Settings\Contracts\SettingsAuditTrail;
use Modules\Shared\Application\ActorResolver;
use Modules\Shared\Application\Exceptions\Conflict;
use Modules\Shared\Application\Exceptions\Unauthenticated;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\PanDetector;

/**
 * POST /privacy/notices (DATA-02): publishes the next version. Versions are never edited. The next number is
 * MAX(version) + 1; the unique version index settles a race (the loser gets 409 and nothing is written).
 */
final readonly class PublishPrivacyNotice
{
    public const MAX_LENGTH = 20_000;

    public function __construct(
        private PrivacyNoticeStore $notices,
        private TransactionManager $transactions,
        private SettingsAuditTrail $audit,
        private ActorResolver $actor,
        private Clock $clock,
    ) {}

    public function handle(string $bodyMd): PrivacyNotice
    {
        $bodyMd = trim($bodyMd);
        if (PanDetector::containsPan($bodyMd)) {
            $message = UpdateSettingsGroup::PAN;
            throw new DomainRuleViolation('VALIDATION_FAILED', '1 field needs attention.', ['errors' => ['body_md' => [$message]]]);
        }
        $actor = $this->actor->currentUserUlid() ?? throw new Unauthenticated;

        return $this->transactions->run(function () use ($bodyMd, $actor): PrivacyNotice {
            $version = $this->notices->latestVersion() + 1;
            if (! $this->notices->insert($version, $bodyMd, $this->clock->now(), $actor)) {
                throw new Conflict('PRIVACY_NOTICE_CONFLICT', 'Someone else published a notice at the same time. Reload and try again.');
            }
            $this->audit->record('privacy_notice.published', 'privacy_notice', null, [], ['version' => $version]);

            return $this->notices->find($version) ?? throw new \LogicException('The notice just published is missing.');
        });
    }
}
