<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Illuminate\Validation\Rule;
use Modules\Privacy\Domain\Incident;
use Modules\Shared\Http\StrictFormRequest;

/** POST (all required fields) and PATCH (any field) on /privacy/incidents. */
final class IncidentRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $create = $this->isMethod('post');
        $need = $create ? 'required' : 'sometimes';
        $text = ['sometimes', 'nullable', 'string', 'max:5000', NoPan::rule()];

        return [
            'title' => [$need, 'string', 'min:3', 'max:200', NoPan::rule()],
            'category' => [$need, 'string', Rule::in(Incident::CATEGORIES)],
            'severity' => [$need, 'string', Rule::in(Incident::SEVERITIES)],
            'discovered_at' => [$need, 'date', 'before_or_equal:now'],
            'is_personal_data_breach' => ['sometimes', 'boolean'],
            'est_subjects' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'],
            'reported_by_note' => ['sometimes', 'nullable', 'string', 'max:200', NoPan::rule()],
            'systems_affected' => $text,
            'data_affected' => $text,
            'containment_actions' => $text,
            'root_cause' => $text,
            'corrective_actions' => $text,
            'lessons_learned' => $text,
            'status' => $create ? ['prohibited'] : ['sometimes', 'string', Rule::in(['open', 'contained'])],
            'npc_notified_at' => $create ? ['prohibited'] : ['sometimes', 'nullable', 'date'],
            'subjects_notified_at' => $create ? ['prohibited'] : ['sometimes', 'nullable', 'date'],
            'reason' => $create ? ['prohibited'] : ['sometimes', 'string', 'max:500', NoPan::rule()],
        ];
    }
}
