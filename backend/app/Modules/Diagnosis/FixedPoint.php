<?php

namespace App\Modules\Diagnosis;

/**
 * Comparaisons et paliers de confiance en entiers, sans flottants approximatifs.
 * Les débits et latences sont ramenés au centième ; les confiances au centième.
 */
final class FixedPoint
{
    public static function hundredths(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)) {
            return $value * 100;
        }

        $raw = is_string($value) ? trim($value) : sprintf('%.8F', (float) $value);
        if ($raw === '' || ! is_numeric($raw)) {
            return null;
        }

        $negative = str_starts_with($raw, '-');
        $raw = ltrim($raw, '+-');
        [$whole, $frac] = array_pad(explode('.', $raw, 2), 2, '0');
        $frac = substr(str_pad($frac, 3, '0'), 0, 3);
        $hundredths = ((int) $whole) * 100 + (int) substr($frac, 0, 2);
        if ((int) $frac[2] >= 5) {
            $hundredths++;
        }

        return $negative ? -$hundredths : $hundredths;
    }

    public static function fromHundredths(int $hundredths): string
    {
        $sign = $hundredths < 0 ? '-' : '';
        $abs = abs($hundredths);

        return $sign.intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function asJsonNumber(int $hundredths): float
    {
        return (float) self::fromHundredths($hundredths);
    }

    public static function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }

    public static function lessThan(mixed $left, mixed $right): bool
    {
        $a = self::hundredths($left);
        $b = self::hundredths($right);

        return $a !== null && $b !== null && $a < $b;
    }

    public static function greaterThan(mixed $left, mixed $right): bool
    {
        $a = self::hundredths($left);
        $b = self::hundredths($right);

        return $a !== null && $b !== null && $a > $b;
    }

    public static function multiplyHundredths(mixed $left, mixed $right): ?int
    {
        $a = self::hundredths($left);
        $b = self::hundredths($right);
        if ($a === null || $b === null) {
            return null;
        }

        return intdiv($a * $b + 50, 100);
    }
}
