<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Dsars;

use Illuminate\Support\Facades\Storage;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditSubject;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;
use Modules\Shared\Application\Images\ImageReencoder;
use Modules\Shared\Application\Images\InvalidImage;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\Exceptions\DomainRuleViolation;
use Modules\Shared\Domain\UlidGenerator;

/**
 * DSAR attachments (ADR 037 item 6): JPEG, PNG and WebP re-encoded (VAL-05), PDF kept as uploaded and only
 * ever served as a download. Private bucket, random keys, no original filename.
 */
final readonly class DsarAttachments
{
    public const DISK = 's3';

    private const MAX_SIDE = 2400;

    public function __construct(
        private TransactionManager $transactions,
        private DsarStore $store,
        private ImageReencoder $images,
        private AuditLogger $audit,
        private Clock $clock,
        private UlidGenerator $ulids,
    ) {}

    /** @return array{id: string, media_type: string, byte_size: int, uploaded_at: string} */
    public function add(string $dsarUlid, string $bytes, string $actor): array
    {
        $dsar = $this->store->find($dsarUlid);
        [$mediaType, $stored] = $this->sniff($bytes);
        $ulid = $this->ulids->generate()->value;
        $key = sprintf('privacy/dsars/%s/%s', $dsarUlid, bin2hex(random_bytes(16)));
        $now = $this->clock->now();

        Storage::disk(self::DISK)->put($key, $stored, ['visibility' => 'private']);
        try {
            $this->transactions->run(function () use ($dsar, $ulid, $key, $mediaType, $stored, $actor, $now, $dsarUlid): void {
                $this->store->insertAttachment([
                    'ulid' => $ulid, 'dsar_id' => $dsar->id, 'object_key' => $key, 'media_type' => $mediaType,
                    'byte_size' => strlen($stored), 'sha256' => hash('sha256', $stored),
                    'uploaded_by' => $actor, 'uploaded_at' => DsarStore::ts($now),
                ]);
                $this->store->event((int) $dsar->id, $actor, 'attachment_added', null, $now);
                $this->audit->record('privacy.dsar_attachment_added', new AuditSubject('privacy.dsar', $dsarUlid), [], ['media_type' => $mediaType]);
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($key);
            throw $e;
        }

        return ['id' => $ulid, 'media_type' => $mediaType, 'byte_size' => strlen($stored), 'uploaded_at' => $now->format('Y-m-d\TH:i:s.v\Z')];
    }

    /** @return array{bytes: string, media_type: string} */
    public function download(string $dsarUlid, string $attachmentUlid, string $actor): array
    {
        $dsar = $this->store->find($dsarUlid);
        $attachment = $this->store->attachment((int) $dsar->id, $attachmentUlid);
        $bytes = Storage::disk(self::DISK)->get((string) $attachment->object_key)
            ?? throw new DomainRuleViolation('ATTACHMENT_MISSING', 'The file is no longer stored.');
        $this->audit->record('privacy.dsar_attachment_downloaded', new AuditSubject('privacy.dsar', $dsarUlid), [], ['attachment' => $attachmentUlid]);

        return ['bytes' => $bytes, 'media_type' => (string) $attachment->media_type];
    }

    /** @return array{0: string, 1: string} media type and the bytes to store */
    private function sniff(string $bytes): array
    {
        if (str_starts_with($bytes, '%PDF-')) {
            return ['application/pdf', $bytes];
        }
        try {
            return match (true) {
                str_starts_with($bytes, "\xFF\xD8\xFF") => ['image/jpeg', $this->images->toJpeg($bytes, self::MAX_SIDE)],
                str_starts_with($bytes, "\x89PNG\r\n\x1A\n") => ['image/png', $this->images->toPng($bytes, self::MAX_SIDE)],
                str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => ['image/webp', $this->images->toWebp($bytes, self::MAX_SIDE)],
                default => throw new InvalidImage('Upload a PDF, JPEG, PNG or WebP file.'),
            };
        } catch (InvalidImage $e) {
            throw new DomainRuleViolation('VALIDATION_FAILED', '1 field needs attention.', ['errors' => ['file' => [$e->getMessage()]]]);
        }
    }
}
