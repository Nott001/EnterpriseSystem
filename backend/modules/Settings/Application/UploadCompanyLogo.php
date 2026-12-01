<?php

declare(strict_types=1);

namespace Modules\Settings\Application;

use Modules\Shared\Application\Images\ImageReencoder;
use Modules\Shared\Application\Images\InvalidImage;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;

/**
 * POST /settings/company/logo (VAL-05): size and type checks, re-encode to PNG, store under a random key, then
 * set company.logo_key through the SettingsWriter (audited as settings.logo_updated). The previous object is
 * deleted only after the commit; a failed save deletes the new object instead.
 */
final readonly class UploadCompanyLogo
{
    public const MAX_BYTES = 5_242_880;

    public const MAX_SIDE = 1024;

    public function __construct(
        private ImageReencoder $images,
        private CompanyLogoStorage $storage,
        private SettingsWriter $writer,
        private TransactionManager $transactions,
    ) {}

    public function handle(string $bytes): SettingsGroupView
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw self::invalid('The logo must be 5 MB or smaller.');
        }
        try {
            $png = $this->images->toPng($bytes, self::MAX_SIDE);
        } catch (InvalidImage $e) {
            throw self::invalid($e->getMessage());
        }

        $key = $this->storage->put($png);
        try {
            return $this->writer->write('company', ['logo_key' => $key], null, 'settings.logo_updated', function (array $before): void {
                $previous = $before['logo_key'] ?? null;
                if (is_string($previous) && $previous !== '') {
                    $this->transactions->afterCommit(fn () => $this->storage->delete($previous));
                }
            });
        } catch (\Throwable $e) {
            $this->storage->delete($key);
            throw $e;
        }
    }

    private static function invalid(string $message): DomainRuleViolation
    {
        return new DomainRuleViolation('UPLOAD_INVALID_IMAGE', $message, ['errors' => ['logo' => [$message]]]);
    }
}
