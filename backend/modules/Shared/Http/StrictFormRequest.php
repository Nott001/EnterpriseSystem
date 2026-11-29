<?php

declare(strict_types=1);

namespace Modules\Shared\Http;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base FormRequest that rejects unknown fields (02 §2, VAL-01, AC-04): any input key (dot-flattened, query
 * string included) that matches no key or wildcard pattern in rules() fails with "This field is not allowed."
 * Subclasses cannot switch this off.
 */
abstract class StrictFormRequest extends FormRequest
{
    public const UNKNOWN_FIELD_MESSAGE = 'This field is not allowed.';

    final protected function shouldFailOnUnknownFields(): bool
    {
        return true;
    }

    final protected function validateNoUnknownFields(Validator $validator): void
    {
        $patterns = array_map(strval(...), array_keys($this->validationRules()));

        foreach ($this->dotInputKeys($this->validationData()) as $inputKey) {
            if (! self::isAllowed($inputKey, $patterns)) {
                $validator->errors()->add(str_replace('\.', '.', $inputKey), self::UNKNOWN_FIELD_MESSAGE);
            }
        }
    }

    /**
     * @param  list<string>  $patterns
     */
    private static function isAllowed(string $inputKey, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if ($pattern === $inputKey) {
                return true;
            }

            if (str_contains($pattern, '*')) {
                $regex = '/^'.str_replace('\*', '(?:[^.\\\\]|\\\\.)+', preg_quote($pattern, '/')).'$/';
                if (preg_match($regex, $inputKey) === 1) {
                    return true;
                }
            }
        }

        return false;
    }
}
