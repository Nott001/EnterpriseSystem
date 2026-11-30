<?php

declare(strict_types=1);

namespace Modules\Audit\Http;

use Illuminate\Validation\ValidationException;
use Modules\Audit\Application\AuditLogFilter;
use Modules\Shared\Http\StrictFormRequest;

/** POST /audit-logs/verify: {from, to}, ISO 8601 with an offset, [from, to), at most 366 days. */
final class VerifyAuditLogsRequest extends StrictFormRequest
{
    public const MAX_DAYS = 366;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', 'max:40'],
            'to' => ['required', 'string', 'max:40'],
        ];
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     *
     * @throws ValidationException
     */
    public function range(): array
    {
        /** @var array<string, string> $input */
        $input = $this->validated();
        $errors = [];
        $from = AuditLogFilter::timestamp($input, 'from', '', $errors);
        $to = AuditLogFilter::timestamp($input, 'to', '', $errors);
        if ($from !== null && $to !== null) {
            if ($to <= $from) {
                $errors['to'] = ['Must be after the start of the range.'];
            } elseif ($to > $from->modify('+'.self::MAX_DAYS.' days')) {
                $errors['to'] = ['Verify at most '.self::MAX_DAYS.' days at a time.'];
            }
        }
        if ($errors !== [] || $from === null || $to === null) {
            throw ValidationException::withMessages($errors);
        }

        return [$from, $to];
    }
}
