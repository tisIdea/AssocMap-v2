<?php

namespace Tests\Unit;

use App\Services\ReportingPreview\Fixture;
use App\Services\ReportingPreview\PredictionDataset;
use PDO;
use PHPUnit\Framework\TestCase;

final class ReportingPreviewPredictionDatasetTest extends TestCase
{
    private static array $records;

    public static function setUpBeforeClass(): void
    {
        Fixture::seed();
        $db = Fixture::read();
        self::$records = array_map(
            fn ($table) => $db->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC),
            ['project_production_cycles', 'project_harvests', 'project_harvest_sales', 'project_issues'],
        );
    }

    public function test_cycle_models_do_not_use_future_harvest_basis_as_a_start_feature(): void
    {
        $rows = PredictionDataset::build(...[...self::$records, '2026-12-27']);
        self::assertNotEmpty($rows['yield']);
        self::assertNotEmpty($rows['delay']);
        foreach (array_merge($rows['yield'], $rows['delay']) as $row) {
            self::assertArrayNotHasKey('weight_basis', $row['features']);
            self::assertArrayNotHasKey('planned_weight_basis', $row['features']);
        }
    }

    public function test_delay_does_not_require_weight_basis_but_fresh_yield_does(): void
    {
        [$cycles, $harvests, $sales, $issues] = self::$records;
        $original = PredictionDataset::build($cycles, $harvests, $sales, $issues, '2026-12-27');
        $id = $original['yield'][0]['id'];
        foreach ($harvests as &$harvest) {
            if ($harvest['cycle_id'] === $id && $harvest['quantity'] > 0) {
                $harvest['weight_basis'] = null;
            }
        }
        unset($harvest);
        $modified = PredictionDataset::build($cycles, $harvests, $sales, $issues, '2026-12-27');
        self::assertNotContains($id, array_column($modified['yield'], 'id'));
        self::assertContains($id, array_column($modified['delay'], 'id'));
    }

    public function test_fresh_yield_excludes_dry_and_preserves_documented_zero_loss(): void
    {
        $rows = PredictionDataset::build(...[...self::$records, '2026-12-27']);
        $yield = array_column($rows['yield'], null, 'id');
        self::assertArrayNotHasKey(Fixture::id(603), $yield);
        self::assertSame(0.0, $yield[Fixture::id(605)]['target']);
        self::assertArrayNotHasKey(Fixture::id(606), $yield);
    }

    public function test_zero_loss_requires_an_explicit_fresh_basis(): void
    {
        [$cycles, $harvests, $sales, $issues] = self::$records;
        foreach (['dry', null] as $basis) {
            $modified = $harvests;
            foreach ($modified as &$harvest) {
                if ($harvest['cycle_id'] === Fixture::id(605)) {
                    $harvest['weight_basis'] = $basis;
                }
            }
            unset($harvest);
            $rows = PredictionDataset::build($cycles, $modified, $sales, $issues, '2026-12-27');
            self::assertNotContains(Fixture::id(605), array_column($rows['yield'], 'id'));
        }
    }

    public function test_cycle_timestamps_use_manila_calendar_dates_for_cutoffs(): void
    {
        [$cycles, $harvests, $sales, $issues] = self::$records;
        foreach ($cycles as &$cycle) {
            if ($cycle['id'] === Fixture::id(601)) {
                $cycle['submitted_at'] = '2026-01-09T16:30:00+00:00';
            }
        }
        unset($cycle);
        foreach ($harvests as &$harvest) {
            if ($harvest['id'] === Fixture::id(802)) {
                $harvest['submitted_at'] = '2026-04-11T16:30:00+00:00';
            }
        }
        unset($harvest);
        $before = PredictionDataset::build($cycles, $harvests, $sales, $issues, '2026-04-11');
        self::assertNotContains(Fixture::id(601), array_column($before['yield'], 'id'));
        $after = PredictionDataset::build($cycles, $harvests, $sales, $issues, '2026-04-12');
        $row = array_column($after['yield'], null, 'id')[Fixture::id(601)];
        self::assertSame('2026-01-10', $row['origin']);
        self::assertSame('2026-04-12', $row['observed']);
    }

    public function test_revenue_requires_consecutive_settled_months_and_timely_review(): void
    {
        [$cycles, $harvests, $sales, $issues] = self::$records;
        self::assertSame([], PredictionDataset::build($cycles, $harvests, $sales, $issues, '2026-12-27')['revenue']);
        $settled = array_filter($sales, fn ($sale) => $sale['id'] !== Fixture::id(905));
        self::assertSame([], PredictionDataset::build($cycles, $harvests, $settled, $issues, '2026-05-31')['revenue']);
        $rows = PredictionDataset::build($cycles, $harvests, $settled, $issues, '2026-06-01')['revenue'];
        self::assertSame([[
            'id' => '2026-05', 'origin' => '2026-05-01', 'observed' => '2026-06-01',
            'target' => 48000.0, 'features' => ['previous_gross' => 42000.0],
        ]], $rows);
        foreach ($settled as &$sale) {
            if ($sale['id'] === Fixture::id(902)) {
                $sale['reviewed_at'] = '2026-05-02';
            }
        }
        unset($sale);
        self::assertSame([], PredictionDataset::build($cycles, $harvests, $settled, $issues, '2026-06-01')['revenue']);
    }

    public function test_issues_use_14_day_maturity_and_exclude_mutable_features(): void
    {
        $rows = PredictionDataset::build(...[...self::$records, '2026-12-23'])['issues'];
        $issues = array_column($rows, null, 'id');
        self::assertCount(3, $issues);
        self::assertSame(0, $issues[Fixture::id(1201)]['target']);
        self::assertSame(1, $issues[Fixture::id(1203)]['target']);
        self::assertSame(['category' => 'unknown'], $issues[Fixture::id(1204)]['features']);
        self::assertArrayNotHasKey(Fixture::id(1202), $issues);

        $rows = PredictionDataset::build(...[...self::$records, '2026-12-24'])['issues'];
        $issues = array_column($rows, null, 'id');
        self::assertSame('2026-12-24', $issues[Fixture::id(1202)]['observed']);
        self::assertSame(1, $issues[Fixture::id(1202)]['target']);
    }
}
