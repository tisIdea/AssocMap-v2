<?php

namespace Tests\Unit;

use App\Services\ReportingPreview\Analytics;
use App\Services\ReportingPreview\DecimalDisplay;
use App\Services\ReportingPreview\Export;
use App\Services\ReportingPreview\Fixture;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use PDOException;
use PHPUnit\Framework\TestCase;

final class ReportingPreviewTest extends TestCase
{
    public function test_reporting_timestamp_filters_use_manila_calendar_day(): void
    {
        $method = new \ReflectionMethod(Analytics::class, 'within');
        $analytics = new Analytics;
        $this->assertFalse($method->invoke($analytics, '2026-01-01T23:30:00Z', ['from' => '2026-01-01', 'to' => '2026-01-01']));
        $this->assertTrue($method->invoke($analytics, '2026-01-01T23:30:00Z', ['from' => '2026-01-02', 'to' => '2026-01-02']));
        $this->assertTrue($method->invoke($analytics, '2026-01-01', ['from' => '2026-01-01', 'to' => '2026-01-01']));
    }
    public static function setUpBeforeClass(): void
    {
        Fixture::seed();
    }

    public function test_totals_and_exclusions_match_the_deterministic_database(): void
    {
        $data = (new Analytics)->data([]);
        $this->assertSame(4, $data['metrics']['projects']);
        $this->assertSame(2, $data['metrics']['active_projects']);
        $this->assertSame(1, $data['metrics']['completed_projects']);
        $this->assertSame(2, $data['metrics']['open_issues']);
        $this->assertSame(4, $data['metrics']['visits']);
        $this->assertSame(['fresh' => '780', 'dry' => '120'], $data['metrics']['harvest_by_basis']);
        $this->assertSame([], $data['metrics']['target_by_basis']);
        $this->assertNull($data['metrics']['target_kg']);
        $this->assertSame('90000', $data['metrics']['gross_revenue']);
        $this->assertSame('14000', $data['metrics']['expenses']);
        $this->assertSame('850', $data['deliveries'][0]['received']);
        $this->assertSame('150', $data['deliveries'][0]['remaining']);
        $this->assertCount(4, $data['deliveries']);
        $this->assertEquals(400, $data['reports']['production']['rows'][0]['original_kg']);
        $this->assertEquals(375, $data['reports']['production']['rows'][0]['adjusted_kg']);
        $this->assertSame('2026-04-20', $data['reports']['production']['rows'][0]['adjusted_due']);
        $this->assertSame(780, array_sum(array_column(array_filter($data['production'], fn ($row) => $row['weight_basis'] === 'fresh'), 'actual')));
        $this->assertSame(90000, array_sum(array_column($data['revenue'], 'gross')));
        $this->assertSame(3, $data['readiness']['yield']['eligible']);
    }

    public function test_date_boundaries_periods_role_scope_and_empty_rows(): void
    {
        $analytics = new Analytics;
        $day = $analytics->data(['from' => '2026-04-12', 'to' => '2026-04-12', 'role' => 'member', 'association' => Fixture::id(1)]);
        $this->assertSame('260', $day['metrics']['harvested_kg']);
        $this->assertSame('0', $day['metrics']['gross_revenue']);
        $this->assertCount(1, $day['timeline']);
        $officer = $analytics->data(['role' => 'field-officer', 'period' => 'quarter']);
        $this->assertSame(3, $officer['metrics']['projects']);
        $this->assertSame('82000', $officer['metrics']['gross_revenue']);
        $this->assertSame('2026-Q1', $officer['production'][0]['period']);
        $member = $analytics->data(['role' => 'member', 'period' => 'year']);
        $this->assertSame(2, $member['metrics']['projects']);
        $this->assertSame('360', $member['metrics']['harvested_kg']);
        $this->assertSame('42000', $member['metrics']['gross_revenue']);
        $this->assertSame('2026', $member['production'][0]['period']);
        $empty = $analytics->data(['from' => '2026-07-05', 'to' => '2026-07-05']);
        $this->assertNull($empty['metrics']['harvested_kg']);
        $this->assertEmpty($empty['timeline']);
        $this->assertNull($empty['production'][0]['actual']);
        $feb = $analytics->data(['association' => Fixture::id(1), 'from' => '2026-02-01', 'to' => '2026-02-28']);
        $this->assertSame('500', $feb['deliveries'][0]['received']);
        $this->assertSame('850', $feb['deliveries'][0]['cumulative_received']);
        $this->assertSame('150', $feb['deliveries'][0]['remaining']);
        $this->assertCount(1, $analytics->data(['type' => 'resolution', 'q' => 'Net damage'])['timeline']);
    }

    public function test_role_scope_rejects_direct_out_of_scope_association_and_project_filters(): void
    {
        $analytics = new Analytics;
        try {
            $analytics->data(['role' => 'field-officer', 'association' => Fixture::id(3)]);
            $this->fail('Out-of-scope association must be denied.');
        } catch (AuthorizationException $exception) {
            $this->assertStringContainsString('outside', $exception->getMessage());
        }

        $this->expectException(AuthorizationException::class);
        $analytics->data(['role' => 'member', 'project' => Fixture::id(102)]);
    }

    public function test_report_detail_rows_match_the_same_filtered_harvest_totals(): void
    {
        $report = (new Analytics)->data(['role' => 'member'])['reports']['production'];
        $this->assertSame('Harvest records', $report['sections'][0]['title']);
        $this->assertSame(360, array_sum(array_column($report['sections'][0]['rows'], 'actual')));
        $empty = (new Analytics)->data(['from' => '2026-07-05', 'to' => '2026-07-05'])['reports']['production'];
        $this->assertSame([], $empty['sections'][0]['rows']);
    }

    public function test_unknown_filter_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Analytics)->data(['commodity' => '999']);
    }

    public function test_readiness_counts_use_the_selected_cutoff_and_do_not_depend_on_evaluation(): void
    {
        $analytics = new Analytics;
        $filters = ['from' => '2026-01-01', 'to' => '2026-01-31'];
        $withoutEvaluation = $analytics->data($filters)['readiness'];
        $withEvaluation = $analytics->data($filters, true)['readiness'];
        foreach ($withoutEvaluation as $key => $entry) {
            $this->assertSame($entry['eligible'], $withEvaluation[$key]['eligible']);
        }
        $this->assertSame(0, $withoutEvaluation['issues']['eligible']);
    }

    public function test_cycle_performance_uses_full_cycle_and_original_estimate(): void
    {
        $analytics = new Analytics;
        $day = $analytics->data(['from' => '2026-04-12', 'to' => '2026-04-12']);
        $rows = $day['reports']['production']['sections'][1]['rows'];
        $this->assertCount(1, $rows);
        $this->assertSame('260', $day['metrics']['harvested_kg']);
        $this->assertSame('360', $rows[0]['actual']);
        $this->assertEquals(400, $rows[0]['expected']);
        $this->assertNull($rows[0]['variance']);
        $this->assertNull($rows[0]['achievement']);
        $this->assertSame('Late', $rows[0]['timing']);
        $lost = $analytics->data(['from' => '2026-08-30', 'to' => '2026-08-30']);
        $this->assertSame('Total Production Loss', $lost['reports']['production']['sections'][1]['rows'][0]['result']);
        $this->assertNull($lost['reports']['production']['sections'][1]['rows'][0]['timing']);
        $this->assertSame('Partially received', $analytics->data([])['deliveries'][0]['progress']);
    }

    public function test_cycle_actual_does_not_combine_unknown_or_mixed_weight_bases(): void
    {
        $method = new \ReflectionMethod(Analytics::class, 'cycleActual');
        $analytics = new Analytics;
        $fresh = ['unit' => 'kg', 'weight_basis' => 'fresh', 'quantity' => 10];
        $dry = ['unit' => 'kg', 'weight_basis' => 'dry', 'quantity' => 5];
        $unknown = ['unit' => 'kg', 'weight_basis' => null, 'quantity' => 5];
        $zero = ['unit' => 'kg', 'weight_basis' => null, 'quantity' => 0];
        $this->assertSame(['mixed', null], $method->invoke($analytics, [$fresh, $dry]));
        $this->assertSame(['unknown', null], $method->invoke($analytics, [$unknown]));
        $this->assertSame(['unknown', 0], $method->invoke($analytics, [$zero]));
        $this->assertSame(['fresh', '10'], $method->invoke($analytics, [$fresh, $zero]));
    }

    public function test_fresh_memory_fixture_preserves_unknown_basis_and_large_decimals(): void
    {
        $db = new \PDO('sqlite::memory:', options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $this->assertSame('', $db->query('PRAGMA database_list')->fetch(\PDO::FETCH_ASSOC)['file']);
        (new \ReflectionMethod(Fixture::class, 'schema'))->invoke(null, $db);
        (new \ReflectionMethod(Fixture::class, 'records'))->invoke(null, $db);
        $db->prepare('UPDATE project_harvests SET weight_basis = NULL, quantity = ? WHERE id = ?')
            ->execute(['9999999999999.999', Fixture::id(801)]);
        $db->prepare('UPDATE project_harvest_sales SET gross_revenue = ? WHERE id = ?')
            ->execute(['9999999999999999.99', Fixture::id(901)]);
        $analytics = new Analytics;
        $filters = (new \ReflectionMethod(Analytics::class, 'filters'))->invoke($analytics, []);
        $data = (new \ReflectionMethod(Analytics::class, 'build'))->invoke($analytics, $filters, false, $db);

        $this->assertSame('9999999999999.999', $data['metrics']['harvest_by_basis']['unknown']);
        $this->assertSame('10000000000077999.99', $data['metrics']['gross_revenue']);
        $this->assertSame('10,000,000,000,077,999.99', DecimalDisplay::format($data['metrics']['gross_revenue'], 2));
        $this->assertSame('9,999,999,999,999.999', DecimalDisplay::format($data['metrics']['harvest_by_basis']['unknown'], 2));
        $reportHarvests = $data['reports']['production']['sections'][0]['rows'];
        $this->assertSame('unknown', $reportHarvests[0]['basis']);
        $this->assertSame('9999999999999.999', $reportHarvests[0]['actual']);

        $export = new Export;
        $report = $data['reports']['production'];
        $pdf = $export->pdf($report, 'Synthetic fixture');
        $this->assertStringContainsString('9999999999999.999', $pdf);
        $this->assertStringContainsString('unknown', $pdf);
        $path = tempnam(sys_get_temp_dir(), 'assocmap-report-test-');
        try {
            file_put_contents($path, $export->xlsx($report, 'Synthetic fixture'));
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            $sheets = '';
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if (str_starts_with($name, 'xl/worksheets/sheet') && str_ends_with($name, '.xml')) {
                    $sheets .= $zip->getFromIndex($index);
                }
            }
            $zip->close();
            $this->assertStringContainsString('9999999999999.999', $sheets);
            $this->assertMatchesRegularExpression('/<c\\b[^>]*\\bt="inlineStr"[^>]*>\\s*<is>\\s*<t[^>]*>9999999999999\\.999<\\/t>/', $sheets);
            $this->assertStringContainsString('unknown', $sheets);
        } finally {
            unlink($path);
        }
    }

    public function test_invalid_date_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Analytics)->data(['from' => '2026-02-30']);
    }

    public function test_runtime_database_connection_is_read_only(): void
    {
        $this->expectException(PDOException::class);
        Fixture::read()->exec('DELETE FROM projects');
    }

    public function test_prediction_readiness_uses_scoped_rows_and_returns_no_forecast(): void
    {
        $models = (new Analytics)->data(['role' => 'member'], evaluatePredictions: true)['readiness'];
        $this->assertSame(['yield', 'delay', 'revenue', 'issues'], array_keys($models));
        foreach ($models as $model) {
            $evaluation = $model['evaluation'];
            $this->assertSame('insufficient_history', $evaluation['status']);
            $this->assertSame($model['eligible'], $evaluation['eligible']);
            $this->assertArrayNotHasKey('forecast', $evaluation);
        }
    }
}
