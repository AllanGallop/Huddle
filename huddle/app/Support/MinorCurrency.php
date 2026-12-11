<?php

namespace App\Support;

use InvalidArgumentException;

class MinorCurrency
{
    public static function toMajorString(int $minor): string
    {
        $negative = $minor < 0;
        $minor = abs($minor);

        return ($negative ? '-' : '').intdiv($minor, 100).'.'.str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function fromMajor(string|int|float $major): int
    {
        if (is_int($major)) {
            return $major * 100;
        }

        if (is_float($major)) {
            $major = number_format($major, 2, '.', '');
        }

        $major = trim($major);

        if ($major === '') {
            return 0;
        }

        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $major)) {
            throw new InvalidArgumentException('Amount must be a decimal with at most two places.');
        }

        $negative = str_starts_with($major, '-');
        $major = ltrim($major, '-');
        [$whole, $fraction] = array_pad(explode('.', $major, 2), 2, '0');
        $fraction = str_pad(substr($fraction, 0, 2), 2, '0', STR_PAD_RIGHT);
        $minor = ((int) $whole * 100) + (int) $fraction;

        return $negative ? -$minor : $minor;
    }
}
