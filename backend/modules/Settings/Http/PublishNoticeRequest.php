<?php

declare(strict_types=1);

namespace Modules\Settings\Http;

use Modules\Settings\Application\PublishPrivacyNotice;
use Modules\Shared\Http\StrictFormRequest;

final class PublishNoticeRequest extends StrictFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body_md' => ['required', 'string', 'max:'.PublishPrivacyNotice::MAX_LENGTH],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'body_md.required' => 'Write the notice before publishing it.',
            'body_md.max' => 'The notice can be at most 20,000 characters.',
        ];
    }
}
