<?php

namespace App\Support;

class Money
{
    private const THREE_DECIMAL_CURRENCIES = ['BHD', 'KWD', 'OMR', 'JOD'];

    public static function decimals(string $currency): int
    {
        return in_array($currency, self::THREE_DECIMAL_CURRENCIES, true) ? 3 : 2;
    }

    /** e.g. "USD 65.00" or "BHD 30.000". */
    public static function format(string $currency, float|string|null $amount): string
    {
        return $currency.' '.number_format((float) $amount, self::decimals($currency));
    }
}
