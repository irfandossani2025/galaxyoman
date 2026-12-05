<?php

namespace App\Support;

use InvalidArgumentException;

final class Decimal
{
    public static function milli(string|int|float $value): int
    {
        $value = (string) $value;
        if (! preg_match('/^(0|[1-9][0-9]{0,8})(\.[0-9]{1,3})?$/', $value)) {
            throw new InvalidArgumentException('Enter a nonnegative number with up to three decimal places.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
    }

    public static function format(int $milli): string
    {
        return sprintf('%d.%03d', intdiv($milli, 1000), $milli % 1000);
    }

    public static function multiply(int $quantityMilli, int $priceMilli): int
    {
        return intdiv($quantityMilli * $priceMilli + 500, 1000);
    }
}
