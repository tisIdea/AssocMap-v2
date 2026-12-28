<?php

namespace App\Services\ReportingPreview;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
use DateTimeZone;

/** Historical projections of already authorized synthetic records. */
final class PredictionDataset
{
    public static function build(array $cycles, array $harvests, array $sales, array $issues, string $asOf): array
    {
        $cycleIds = array_column(array_filter($cycles, fn ($cycle) => $cycle['status'] !== 'voided'), 'id');
        $effective = array_filter($harvests, fn ($row) => $row['voided_at'] === null
            && in_array($row['cycle_id'], $cycleIds, true));
        $byCycle = [];
        foreach ($effective as $row) {
            $byCycle[$row['cycle_id']][] = $row;
        }

        $yield = $delay = [];
        foreach ($cycles as $cycle) {
            // Harvest weight basis is only known later and is never a cycle-start feature.
            $records = $byCycle[$cycle['id']] ?? [];
            $finals = array_values(array_filter($records, fn ($row) => $row['kind'] === 'final'));
            $origin = self::day($cycle['submitted_at']);
            if (! in_array($cycle['status'], ['completed', 'lost'], true) || count($finals) !== 1
                || $origin === null || $origin > $asOf || $origin < $cycle['started_on']) {
                continue;
            }
            $final = $finals[0];
            $finalDate = self::day($final['harvest_date']);
            if ($finalDate === null || $finalDate < $origin || $finalDate > $asOf
                || ! self::known($final['submitted_at'], $asOf) || $cycle['stocked_count'] <= 0) {
                continue;
            }

            $features = [
                'commodity' => (string) $cycle['commodity_id'],
                'production_system' => $cycle['production_system'],
                'stocked_count' => (int) $cycle['stocked_count'],
                'expected_kg' => $cycle['expected_kg'] === null ? null : (float) $cycle['expected_kg'],
                'culture_days' => $cycle['culture_duration_days'] === null ? null : (int) $cycle['culture_duration_days'],
            ];
            if ($cycle['status'] === 'completed' && $features['culture_days'] !== null
                && ($due = self::day($cycle['expected_harvest_on'])) !== null && $due >= $origin) {
                $delay[] = self::row($cycle['id'], $origin, max($finalDate, self::day($final['submitted_at'])),
                    (int) ($finalDate > $due), $features);
            }
            $total = BigDecimal::zero();
            $observed = $finalDate;
            $positiveRecords = array_filter($records, fn ($record) => $record['quantity'] > 0);
            // A zero-only cycle needs a recorded fresh basis too; zero from a dry
            // operation is not evidence that the fresh-yield target is observed.
            if ($positiveRecords === [] && array_filter($records, fn ($record) => ($record['weight_basis'] ?? null) !== 'fresh') !== []) {
                continue;
            }
            foreach ($records as $record) {
                $date = self::day($record['harvest_date']);
                // Yield is specifically fresh kilograms. Unknown, dry, or mixed positive
                // harvests cannot supply this target; a documented zero adds no weight.
                if ($record['unit'] !== 'kg' || ($record['quantity'] > 0 && $record['weight_basis'] !== 'fresh')
                    || $date === null || $date < $cycle['started_on'] || $date > $finalDate
                    || ! self::known($record['submitted_at'], $asOf) || $record['quantity'] < 0) {
                    continue 2;
                }
                $total = $total->plus((string) $record['quantity']);
                $observed = max($observed, self::day($record['submitted_at']));
            }
            $yield[] = self::row($cycle['id'], $origin, $observed, $total->toFloat(), $features);
        }

        return [
            'yield' => $yield,
            'delay' => $delay,
            'revenue' => self::revenue($sales, array_column($effective, null, 'id'), $asOf),
            'issues' => self::issues($issues, $asOf),
        ];
    }

    private static function revenue(array $sales, array $harvests, string $asOf): array
    {
        $months = $unsettled = [];
        foreach ($sales as $sale) {
            $date = self::day($sale['sale_date']);
            if ($date === null || $date > $asOf || ! isset($harvests[$sale['harvest_id']])) {
                continue;
            }
            $month = substr($date, 0, 7);
            if (! self::known($sale['submitted_at'], $asOf) || ! self::known($sale['reviewed_at'], $asOf)
                || ! self::known($harvests[$sale['harvest_id']]['submitted_at'], $asOf) || $sale['status'] === 'pending_verification') {
                $unsettled[$month] = true;

                continue;
            }
            if ($sale['status'] !== 'verified') {
                continue;
            }
            $months[$month] ??= ['gross' => BigDecimal::zero(), 'known' => $date];
            $months[$month]['gross'] = $months[$month]['gross']->plus((string) $sale['gross_revenue']);
            $months[$month]['known'] = max($months[$month]['known'], self::day($sale['reviewed_at']),
                self::day($sale['submitted_at']), self::day($harvests[$sale['harvest_id']]['submitted_at']));
        }

        ksort($months);
        $rows = [];
        foreach ($months as $month => $outcome) {
            $origin = $month.'-01';
            $start = new DateTimeImmutable($origin);
            $previous = $start->modify('-1 month')->format('Y-m');
            $monthClosed = $start->modify('+1 month')->format('Y-m-d');
            $observed = max($monthClosed, $outcome['known']);
            // A missing month is unknown, and late verification cannot inform an earlier prediction.
            if (isset($unsettled[$month]) || isset($unsettled[$previous]) || ! isset($months[$previous])
                || $months[$previous]['known'] >= $origin || $observed > $asOf) {
                continue;
            }
            $rows[] = self::row($month, $origin, $observed, $outcome['gross']->toFloat(),
                ['previous_gross' => $months[$previous]['gross']->toFloat()]);
        }

        return $rows;
    }

    private static function issues(array $issues, string $asOf): array
    {
        $zone = new DateTimeZone('Asia/Manila');
        $rows = [];
        foreach ($issues as $issue) {
            $origin = self::day($issue['submitted_at']);
            if ($origin === null || $origin > $asOf || strlen($issue['submitted_at']) <= 10) {
                continue;
            }
            $deadline = (new DateTimeImmutable($issue['submitted_at'], $zone))->modify('+14 days');
            $observed = $deadline->setTimezone($zone)->format('Y-m-d');
            if ($observed > $asOf) {
                continue;
            }
            $resolvedAt = $issue['resolved_at'];
            if ($issue['status'] === 'resolved' && (self::day($resolvedAt) === null || strlen($resolvedAt) <= 10)) {
                continue;
            }
            $resolution = $resolvedAt === null ? null : new DateTimeImmutable($resolvedAt, $zone);
            if ($resolution !== null && $resolution < new DateTimeImmutable($issue['submitted_at'], $zone)) {
                continue;
            }
            // Current category can reflect later edits; an intake-time snapshot would make it usable.
            $rows[] = self::row($issue['id'], $origin, $observed,
                (int) ($resolution === null || $resolution > $deadline), ['category' => 'unknown']);
        }

        return $rows;
    }

    private static function known(?string $date, string $asOf): bool
    {
        $day = self::day($date);

        return $day !== null && $day <= $asOf;
    }

    private static function day(?string $value): ?string
    {
        if ($value === null || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:$|[ T])/', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        // Date-only fields are local calendar dates. Timestamps may carry an
        // offset and must be converted before applying the Manila cutoff.
        if (strlen($value) === 10) {
            return $value;
        }

        try {
            $zone = new DateTimeZone('Asia/Manila');

            return (new DateTimeImmutable($value, $zone))->setTimezone($zone)->format('Y-m-d');
        } catch (\Exception) {
            return null;
        }
    }

    private static function row(string $id, string $origin, string $observed, int|float $target, array $features): array
    {
        return compact('id', 'origin', 'observed', 'target', 'features');
    }
}
