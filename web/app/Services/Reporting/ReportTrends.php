<?php

namespace App\Services\Reporting;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

final class ReportTrends
{
    private const HARVEST = [
        'unclassified' => ['Harvest', 'actual'],
        'fresh' => ['Fresh', 'fresh'],
        'dry' => ['Dry', 'dry'],
    ];

    private const FINANCE = ['revenue' => ['Verified sales', 'actual'], 'expense' => ['Verified expenses', 'expense']];

    public function build(array $sections, string $period): array
    {
        $harvest = [];
        $bases = [];
        foreach ($sections['commodity']['rows'] as $row) {
            if ($row['unit'] !== 'kg' || $row['harvest'] === null) {
                continue;
            }
            $label = $row['period'];
            $basis = $row['weight_basis'] ?? 'unclassified';
            $bases[$basis] = true;
            $harvest[$label][$basis] = (string) BigDecimal::of($harvest[$label][$basis] ?? 0)->plus($row['harvest']);
        }
        $columns = array_intersect_key(self::HARVEST, $bases);
        if (isset($columns['unclassified']) && count($columns) > 1) {
            $columns['unclassified'][0] = 'Other harvests';
        }
        $charts = ['harvest' => [
            'title' => 'Harvest by period (kg)', 'columns' => $columns, 'rows' => $harvest,
        ]];
        if (isset($sections['amounts'])) {
            $charts['finance'] = [
                'title' => 'Verified amounts by period (PHP)', 'columns' => self::FINANCE,
                'rows' => array_column($sections['amounts']['rows'], null, 'period'),
            ];
        }

        $months = match ($period) {
            'yearly' => 12, 'quarterly' => 3, default => 1,
        };
        foreach ($charts as $name => $chart) {
            $charts[$name]['rows'] = $this->continuousRows($chart['rows'], $period, $months);
        }

        return $charts;
    }

    public static function label(string $date, string $period): string
    {
        return match ($period) {
            'yearly' => substr($date, 0, 4),
            'quarterly' => substr($date, 0, 4).' Q'.ceil((int) substr($date, 5, 2) / 3),
            default => substr($date, 0, 7),
        };
    }

    /** Leave gaps in the line where there is no observation. Bound the chart independently of the report. */
    private function continuousRows(array $rows, string $period, int $months): array
    {
        if (! $rows) {
            return [];
        }
        ksort($rows);
        $last = (string) array_key_last($rows);
        $month = match ($period) {
            'yearly' => 1, 'quarterly' => 1 + 3 * ((int) substr($last, -1) - 1), default => (int) substr($last, 5, 2),
        };
        $date = CarbonImmutable::createMidnightDate((int) substr($last, 0, 4), $month, 1, 'Asia/Manila');
        $result = [];
        while ($date->year > 0 && count($result) < 24) {
            $label = self::label($date->toDateString(), $period);
            $result[] = ['period' => $label] + ($rows[$label] ?? []);
            if ($label === (string) array_key_first($rows)) {
                break;
            }
            $date = $date->subMonths($months);
        }

        return array_reverse($result);
    }
}
