<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Dsars;

use DateTimeImmutable;
use DateTimeZone;
use Modules\Privacy\Infrastructure\Dsars\DsarStore;

/** The DSAR resource (ADR 037 items 7 and 12): requester details only on the detail view. */
final readonly class DsarPresenter
{
    public function __construct(private DsarStore $store, private SubjectResolver $subjects) {}

    /** @return array<string, mixed> */
    public function item(\stdClass $row): array
    {
        $outcome = $row->outcome === null ? null : json_decode((string) $row->outcome, true);

        return [
            'id' => $row->ulid,
            'type' => $row->type,
            'status' => $row->status,
            'subject' => [
                'employee_id' => $row->subject_employee_ulid,
                'user_id' => $row->subject_user_ulid,
                'display_name' => $this->subjects->displayName($row->subject_employee_ulid, $row->subject_user_ulid),
            ],
            'received_at' => self::iso($row->received_at),
            'due_at' => self::iso($row->due_at),
            'verified_by' => $row->verified_by,
            'verified_at' => self::iso($row->verified_at),
            'legal_basis_note' => $row->legal_basis_note,
            'outcome' => is_array($outcome) ? ($outcome['note'] ?? null) : $row->outcome,
            'outcome_summary' => is_array($outcome) && isset($outcome['categories']) ? ['categories' => $outcome['categories']] : null,
            'closed_at' => self::iso($row->closed_at),
            'created_at' => self::iso($row->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(\stdClass $row): array
    {
        $requester = $this->store->requester($row);

        return $this->item($row) + [
            'requester_name' => $requester['name'],
            'requester_contact' => $requester['contact'],
            'events' => array_map(fn (\stdClass $e): array => [
                'action' => $e->action, 'actor_id' => $e->actor_ulid, 'note' => $e->note, 'occurred_at' => self::iso($e->occurred_at),
            ], $this->store->events((int) $row->id)),
            'attachments' => array_map(fn (\stdClass $a): array => [
                'id' => $a->ulid, 'media_type' => $a->media_type, 'byte_size' => (int) $a->byte_size, 'uploaded_at' => self::iso($a->uploaded_at),
            ], $this->store->attachments((int) $row->id)),
        ];
    }

    public static function iso(mixed $value): ?string
    {
        return $value === null ? null
            : (new DateTimeImmutable((string) $value, new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }
}
