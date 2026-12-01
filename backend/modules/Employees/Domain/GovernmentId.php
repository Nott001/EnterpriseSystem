<?php

declare(strict_types=1);

namespace Modules\Employees\Domain;

/**
 * A government ID normalised to ASCII digits (spec 07 §2). Input may separate digit groups with spaces or
 * hyphens; anything else, or the wrong length, is refused.
 */
final readonly class GovernmentId
{
    private function __construct(
        public GovernmentIdKind $kind,
        public string $digits,
    ) {}

    /** @throws InvalidGovernmentId */
    public static function fromInput(GovernmentIdKind $kind, string $input): self
    {
        $trimmed = trim($input);
        if (preg_match('/^[0-9][0-9 -]*$/', $trimmed) !== 1) {
            throw new InvalidGovernmentId($kind);
        }
        $digits = str_replace([' ', '-'], '', $trimmed);
        if (! in_array(strlen($digits), $kind->lengths(), true)) {
            throw new InvalidGovernmentId($kind);
        }

        return new self($kind, $digits);
    }

    /** Stored digits read back from the database (already validated when written). */
    public static function fromStored(GovernmentIdKind $kind, string $digits): self
    {
        return new self($kind, $digits);
    }

    public function display(): string
    {
        $parts = [];
        $offset = 0;
        foreach ($this->kind->groups(strlen($this->digits)) as $size) {
            $parts[] = substr($this->digits, $offset, $size);
            $offset += $size;
        }

        return implode('-', $parts);
    }

    public function lastFour(): string
    {
        return substr($this->digits, -4);
    }

    /**
     * What the blind index is computed from. Prefixed by kind so an SSS and a TIN never share an index; a TIN
     * uses its first 9 digits so the branch code doesn't hide a duplicate taxpayer (ADR 028 item 6).
     */
    public function blindIndexInput(): string
    {
        $value = $this->kind === GovernmentIdKind::Tin ? substr($this->digits, 0, 9) : $this->digits;

        return $this->kind->value.':'.$value;
    }
}
