<?php

namespace Tests\Unit;

use App\Services\Reporting\ReportTrends;
use PHPUnit\Framework\TestCase;

final class ReportTrendsTest extends TestCase
{
    public function test_harvest_labels_distinguish_plain_kilograms_from_fresh_and_dry_weights(): void
    {
        $rows = [['period' => '2024-01', 'unit' => 'kg', 'weight_basis' => null, 'harvest' => '20']];
        $trends = new ReportTrends;
        $plain = $trends->build(['commodity' => ['rows' => $rows]], 'monthly');
        self::assertSame('Harvest', $plain['harvest']['columns']['unclassified'][0]);

        foreach (['fresh' => '10', 'dry' => '2'] as $basis => $quantity) {
            $rows[] = ['period' => '2024-01', 'unit' => 'kg', 'weight_basis' => $basis, 'harvest' => $quantity];
        }
        $mixed = $trends->build(['commodity' => ['rows' => $rows]], 'monthly');
        self::assertSame(['Other harvests', 'Fresh', 'Dry'], array_column($mixed['harvest']['columns'], 0));
        self::assertSame(['period' => '2024-01', 'unclassified' => '20', 'fresh' => '10', 'dry' => '2'], $mixed['harvest']['rows'][0]);
    }

    public function test_charts_preserve_recorded_periods_exact_decimals_and_separate_bases(): void
    {
        $rows = [];
        $money = [];
        foreach (['2023-11', '2023-12', '2024-01', '2024-02'] as $index => $period) {
            $rows[] = ['period' => $period, 'unit' => 'kg', 'weight_basis' => 'fresh', 'harvest' => ['0', '2.222', '3.333', '1000'][$index]];
            $rows[] = ['period' => $period, 'unit' => 'kg', 'weight_basis' => 'dry', 'harvest' => '8.001'];
            $money[] = ['period' => $period, 'revenue' => '9999999999999.99', 'expense' => $index === 1 ? null : '0.00'];
        }
        $rows[] = ['period' => '2024-01', 'unit' => 'kg', 'weight_basis' => 'fresh', 'harvest' => '1.000'];
        $rows[] = ['period' => '2024-01', 'unit' => 'bags', 'weight_basis' => 'fresh', 'harvest' => '80'];
        $sections = ['commodity' => ['rows' => $rows], 'amounts' => ['rows' => $money]];
        $charts = (new ReportTrends)->build($sections, 'monthly');
        self::assertSame(['2023-11', '2023-12', '2024-01', '2024-02'], array_column($charts['harvest']['rows'], 'period'));
        self::assertSame(['period' => '2024-01', 'fresh' => '4.333', 'dry' => '8.001'], $charts['harvest']['rows'][2]);
        self::assertSame($money, $charts['finance']['rows']);
    }

    public function test_calendar_gaps_are_unavailable_and_yearly_data_stays_bounded(): void
    {
        $rows = [];
        foreach (['2023 Q3', '2024 Q1'] as $period) {
            $rows[] = ['period' => $period, 'unit' => 'kg', 'weight_basis' => null, 'harvest' => '0.000'];
        }
        $result = (new ReportTrends)->build(['commodity' => ['rows' => $rows]], 'quarterly');
        self::assertSame(['period' => '2023 Q4'], $result['harvest']['rows'][1]);
        self::assertArrayNotHasKey('finance', $result);
        $rows[0]['period'] = '0001';
        $rows[1]['period'] = '2023';
        $yearly = (new ReportTrends)->build(['commodity' => ['rows' => $rows]], 'yearly');
        self::assertCount(24, $yearly['harvest']['rows']);
        self::assertSame('2023', $yearly['harvest']['rows'][23]['period']);
    }

    public function test_empty_history_does_not_generate_periods(): void
    {
        $charts = (new ReportTrends)->build(['commodity' => ['rows' => []]], 'monthly');
        self::assertSame([], $charts['harvest']['rows']);
    }
}
