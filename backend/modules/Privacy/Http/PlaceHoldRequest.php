<?php

declare(strict_types=1);

namespace Modules\Privacy\Http;

use Illuminate\Validation\Rule;
use Modules\Privacy\Domain\LegalHold;
use Modules\Shared\Http\StrictFormRequest;

final class PlaceHoldRequest extends StrictFormRequest
{
    public const ULID_PATTERN = '/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/';

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject_type' => ['required', 'string', Rule::in(LegalHold::SUBJECT_TYPES)],
            'subject_ulid' => ['required', 'string', 'regex:'.self::ULID_PATTERN],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
