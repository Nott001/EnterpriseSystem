<?php

declare(strict_types=1);

namespace Modules\Employees\Domain;

/**
 * The employee number template from `employees.number_pattern` (ADR 028 item 5): literal A–Z 0–9 - _ /, the
 * tokens {YYYY} and {YY}, and exactly one {seq:N} (N 3–6). The sequence is zero-padded to N and grows wider past
 * it rather than being cut.
 */
final readonly class EmployeeNumberPattern
{
    /** Same rule as the setting (Employees\ModuleServiceProvider::NUMBER_PATTERN). */
    private const RULE = '/^(?:[A-Z0-9_\/-]|\{YYYY\}|\{YY\})*\{seq:[3-6]\}(?:[A-Z0-9_\/-]|\{YYYY\}|\{YY\})*$/';

    public const MAX_LENGTH = 20;

    private function __construct(private string $pattern) {}

    public static function parse(string $pattern): self
    {
        if (strlen($pattern) > self::MAX_LENGTH || preg_match(self::RULE, $pattern) !== 1) {
            throw new \InvalidArgumentException('The employee number pattern is not valid.');
        }

        return new self($pattern);
    }

    /** @throws \OverflowException When the number would exceed 20 characters (hr_employees.employee_no). */
    public function render(int $year, int $sequence): string
    {
        $number = (string) preg_replace_callback(
            '/\{YYYY\}|\{YY\}|\{seq:([3-6])\}/',
            fn (array $m): string => match ($m[0]) {
                '{YYYY}' => sprintf('%04d', $year),
                '{YY}' => sprintf('%02d', $year % 100),
                default => str_pad((string) $sequence, (int) ($m[1] ?? 0), '0', STR_PAD_LEFT),
            },
            $this->pattern,
        );
        if (strlen($number) > self::MAX_LENGTH) {
            throw new \OverflowException('The employee number no longer fits in 20 characters. Shorten the pattern.');
        }

        return $number;
    }
}
