<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Passwords;

/**
 * AUTH-02: 12–128 characters, any Unicode, no composition rules; not on the breached list; must not contain
 * the username, the email local part, or a display-name word of four or more letters.
 */
final readonly class PasswordPolicy
{
    public const MIN = 12;

    public const MAX = 128;

    public function __construct(private BreachedPasswordList $breached) {}

    /** @return list<'TOO_SHORT'|'TOO_LONG'|'BREACHED'|'CONTAINS_PERSONAL_INFO'> */
    public function violations(string $password, PasswordContext $ctx, int $minLength = self::MIN): array
    {
        $length = mb_strlen($password, 'UTF-8');
        if ($length < max(self::MIN, $minLength)) {
            return ['TOO_SHORT'];
        }
        if ($length > self::MAX) {
            return ['TOO_LONG'];
        }

        $normal = self::normalise($password);
        $violations = [];
        if ($this->breached->contains($normal)) {
            $violations[] = 'BREACHED';
        }
        foreach (self::personalTerms($ctx) as $term) {
            if (str_contains($normal, $term)) {
                $violations[] = 'CONTAINS_PERSONAL_INFO';
                break;
            }
        }

        return $violations;
    }

    public static function normalise(string $value): string
    {
        $nfkc = \Normalizer::normalize($value, \Normalizer::FORM_KC);

        return mb_strtolower($nfkc === false ? $value : $nfkc, 'UTF-8');
    }

    /** @return list<string> */
    private static function personalTerms(PasswordContext $ctx): array
    {
        $terms = [self::normalise($ctx->username)];
        if ($ctx->email !== null && str_contains($ctx->email, '@')) {
            $terms[] = self::normalise(strstr($ctx->email, '@', true) ?: '');
        }
        foreach (preg_split('/[^\p{L}]+/u', self::normalise($ctx->displayName)) ?: [] as $word) {
            if (mb_strlen($word, 'UTF-8') >= 4) {
                $terms[] = $word;
            }
        }

        return array_values(array_filter($terms, fn (string $t) => $t !== ''));
    }
}
