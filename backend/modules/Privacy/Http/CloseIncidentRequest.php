<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Modules\Shared\Http\StrictFormRequest;

final class CloseIncidentRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $text = ['sometimes', 'nullable', 'string', 'max:5000', NoPan::rule()];

        return [
            'root_cause' => $text,
            'corrective_actions' => $text,
            'lessons_learned' => $text,
            'npc_notified_at' => ['sometimes', 'nullable', 'date'],
            'subjects_notified_at' => ['sometimes', 'nullable', 'date'],
            'subjects_not_notified_reason' => ['sometimes', 'nullable', 'string', 'max:500', NoPan::rule()],
        ];
    }
}
