<?php

declare(strict_types=1);

namespace Modules\Audit\Application;

/** What one audit archive run wrote and removed from the live chain (ADR 036 item 18). */
final readonly class ArchiveManifest
{
    public function __construct(
        public string $file,
        public string $manifestFile,
        public int $firstId,
        public int $lastId,
        public string $lastHash,
        public int $rowCount,
        public string $sha256,
        public string $createdAt,
        public int $ruleVersion,
    ) {}

    /** @return array<string, int|string> */
    public function toArray(): array
    {
        return [
            'file' => $this->file,
            'manifest_file' => $this->manifestFile,
            'first_id' => $this->firstId,
            'last_id' => $this->lastId,
            'last_hash' => $this->lastHash,
            'row_count' => $this->rowCount,
            'sha256' => $this->sha256,
            'created_at' => $this->createdAt,
            'rule_version' => $this->ruleVersion,
        ];
    }
}
