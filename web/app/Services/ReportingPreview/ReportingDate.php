<?php

namespace App\Services\ReportingPreview;

use DateTimeImmutable;
use DateTimeZone;

/** Calendar dates are kept unchanged; timestamps are interpreted in Manila time. */
final class ReportingDate
{
    public static function localDay(string $value): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            return $value;
        }
        $zone = new DateTimeZone('Asia/Manila');

        return (new DateTimeImmutable($value, $zone))->setTimezone($zone)->format('Y-m-d');
    }
}
