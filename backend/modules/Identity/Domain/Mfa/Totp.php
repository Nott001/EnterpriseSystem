<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Mfa;

/** TOTP per RFC 6238: HMAC-SHA1, 30-second steps, 6 digits, ±1 step of clock drift (ADR 017). */
final class Totp
{
    public const PERIOD = 30;

    private const DIGITS = 6;

    private const DRIFT_STEPS = 1;

    public function generateSecret(): string
    {
        return Base32::encode(random_bytes(20));
    }

    public function codeAt(string $secret, int $step): string
    {
        $hmac = hash_hmac('sha1', pack('J', $step), Base32::decode($secret), true);
        $offset = ord($hmac[19]) & 0x0F;
        $value = ((ord($hmac[$offset]) & 0x7F) << 24)
            | (ord($hmac[$offset + 1]) << 16)
            | (ord($hmac[$offset + 2]) << 8)
            | ord($hmac[$offset + 3]);

        return str_pad((string) ($value % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * @return int|null The matched step, or null when the code is wrong or its step was already used.
     */
    public function verify(string $secret, string $code, int $unixTime, ?int $lastUsedStep): ?int
    {
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }
        $current = intdiv($unixTime, self::PERIOD);
        for ($step = $current - self::DRIFT_STEPS; $step <= $current + self::DRIFT_STEPS; $step++) {
            if (hash_equals($this->codeAt($secret, $step), $code)) {
                return ($lastUsedStep !== null && $step <= $lastUsedStep) ? null : $step;
            }
        }

        return null;
    }

    public function otpauthUri(string $issuer, string $account, string $secret): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            rawurlencode($issuer),
            rawurlencode($account),
            $secret,
            rawurlencode($issuer),
            self::DIGITS,
            self::PERIOD,
        );
    }
}
