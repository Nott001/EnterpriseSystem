<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Incidents;

use Modules\Privacy\Application\Dsars\DsarPresenter;
use Modules\Privacy\Infrastructure\Incidents\IncidentStore;

/** The incident resource (spec 12 §2.1 item 6). */
final readonly class IncidentPresenter
{
    public function __construct(private IncidentStore $store) {}

    /** @return array<string, mixed> */
    public function item(\stdClass $row): array
    {
        return [
            'id' => $row->ulid,
            'title' => $row->title,
            'category' => $row->category,
            'severity' => $row->severity,
            'status' => $row->status,
            'is_personal_data_breach' => (bool) $row->is_personal_data_breach,
            'discovered_at' => DsarPresenter::iso($row->discovered_at),
            'npc_deadline_at' => DsarPresenter::iso($row->npc_deadline_at),
            'npc_notified_at' => DsarPresenter::iso($row->npc_notified_at),
            'subjects_notified_at' => DsarPresenter::iso($row->subjects_notified_at),
            'est_subjects' => $row->est_subjects === null ? null : (int) $row->est_subjects,
            'closed_at' => DsarPresenter::iso($row->closed_at),
            'created_at' => DsarPresenter::iso($row->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(\stdClass $row): array
    {
        $detail = $this->item($row);
        foreach (['reported_by_note', 'systems_affected', 'data_affected', 'containment_actions', 'root_cause', 'corrective_actions', 'lessons_learned'] as $field) {
            $detail[$field] = $row->{$field};
        }
        $detail['created_by'] = $row->created_by;
        $detail['events'] = array_map(fn (\stdClass $e): array => [
            'action' => $e->action, 'actor_id' => $e->actor_ulid, 'note' => $e->note, 'occurred_at' => DsarPresenter::iso($e->occurred_at),
        ], $this->store->events((int) $row->id));

        return $detail;
    }
}
