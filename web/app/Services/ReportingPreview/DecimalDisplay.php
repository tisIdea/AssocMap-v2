<?php

namespace App\Services\ReportingPreview;

use Brick\Math\BigDecimal;

/** Format exact decimal strings without passing through a floating-point value. */
final class DecimalDisplay
{
    public static function format(int|float|string|null $number, int $minimumScale = 0): string
    {
        if ($number === null || $number === '') {
            return '—';
        }

        $decimal = BigDecimal::of((string) $number);
        $value = (string) $decimal->toScale(max($minimumScale, $decimal->getScale()));
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, null);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);

        return $whole.($fraction === null ? '' : '.'.$fraction);
    }
}
