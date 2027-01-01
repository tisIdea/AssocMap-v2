<?php

namespace Tests\Unit;

use App\Services\Reporting\ReportDashboard;
use PHPUnit\Framework\TestCase;

final class ReportDashboardTest extends TestCase
{
    public function test_dashboard_separates_comparable_quantities_and_preserves_the_full_action_order(): void
    {
        $row = ['commodity' => 'Seaweed', 'system' => 'Lines', 'unit' => 'kg', 'weight_basis' => 'fresh', 'harvest' => '0.125'];
        $sections = [
            'commodity' => ['rows' => [$row, $row, ['weight_basis' => 'dry'] + $row, ['unit' => 'bags'] + $row, ['system' => 'Raft'] + $row]],
            'followup' => ['rows' => [['severity' => null], ['severity' => 'high'], ['severity' => 'critical']]],
            'issues' => ['rows' => [['severity' => null, 'corrective' => 'Recorded'], ['severity' => 'high', 'corrective' => 'Not recorded']]],
            'visits' => ['rows' => [['date' => '2026-01-01'], ['date' => '2026-03-31']]],
            'delivery' => ['rows' => [['approved' => '100.000', 'received' => '112.125'], ['approved' => null, 'received' => '0']]],
        ];
        $panel = (new ReportDashboard)->present(['filters' => ['tab' => 'overview', 'period' => 'quarterly'],
            'sections' => $sections, 'status' => collect([['period' => 'Completed', 'actual' => 2]])]);

        self::assertSame(2, $panel['completed']);
        self::assertCount(4, $panel['commodities']);
        self::assertSame('0.250', (string) $panel['commodities'][0]['totals']['Seaweed']);
        self::assertSame(['critical', 'high', null], $panel['attention']->pluck('severity')->all());
        self::assertNull($sections['followup']['rows'][0]['severity']);
        self::assertSame(['unrated' => 1, 'high' => 1], $panel['severities']->all());
        self::assertSame(1, $panel['corrective']);
        self::assertSame([['period' => '2026 Q1', 'actual' => 2]], $panel['visits']->all());
        self::assertSame(['112.13', null], $panel['deliveries']->pluck('percent')->all());
    }
}
