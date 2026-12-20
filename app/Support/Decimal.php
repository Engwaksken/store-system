<?php

namespace App\Support;

use App\Exceptions\WorkflowException;

/** Exact decimal helpers (bcmath) so quantities and money never suffer float rounding. */
final class Decimal
{
    public static function of(mixed $value, int $scale = 3): string
    {
        $s = trim((string) $value);
        if (! preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            throw new WorkflowException("Invalid number: {$s}");
        }

        return bcadd($s, '0', $scale);
    }

    /** "2.500" -> "2.5", "3.000" -> "3" (for display). */
    public static function trim(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    public static function cmp(string|int|float|null $a, string|int|float|null $b, int $scale = 3): int
    {
        return bccomp((string) ($a ?? 0), (string) ($b ?? 0), $scale);
    }
}
