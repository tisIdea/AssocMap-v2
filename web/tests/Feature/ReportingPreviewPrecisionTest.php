<?php

namespace Tests\Feature;

use App\Services\ReportingPreview\Analytics;
use App\Services\ReportingPreview\DecimalDisplay;
use App\Services\ReportingPreview\Fixture;
use PDO;
use ReflectionMethod;
use Tests\TestCase;

final class ReportingPreviewPrecisionTest extends TestCase
{
    public function test_fresh_fixture_values_render_exactly_in_overview_and_report_views(): void
    {
        $db = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->assertSame('', $db->query('PRAGMA database_list')->fetch(PDO::FETCH_ASSOC)['file']);
        (new ReflectionMethod(Fixture::class, 'schema'))->invoke(null, $db);
        (new ReflectionMethod(Fixture::class, 'records'))->invoke(null, $db);
        $db->prepare('UPDATE project_harvests SET weight_basis = NULL, quantity = ? WHERE id = ?')
            ->execute(['9999999999999.999', Fixture::id(801)]);
        $db->prepare('UPDATE project_harvest_sales SET gross_revenue = ? WHERE id = ?')
            ->execute(['9999999999999999.99', Fixture::id(901)]);
        $analytics = new Analytics;
        $filters = (new ReflectionMethod(Analytics::class, 'filters'))->invoke($analytics, []);
        $data = (new ReflectionMethod(Analytics::class, 'build'))->invoke($analytics, $filters, false, $db);

        $html = view('reporting-preview.overview', [
            'data' => $data,
            'filters' => $filters,
            'format' => static fn ($number, int $precision = 0) => DecimalDisplay::format($number, $precision),
            'link' => static fn (array $params = []) => '/reporting-preview?'.http_build_query($params),
        ])->render();
        $this->assertStringContainsString('9,999,999,999,999.999', $html);
        $this->assertStringContainsString('10,000,000,000,077,999.99', $html);
        $this->assertStringContainsString('Unknown basis actual', $html);

        $report = view('reporting-preview.report-table', [
            'section' => $data['reports']['production']['sections'][0],
        ])->render();
        $this->assertStringContainsString('9999999999999.999', $report);
        $this->assertStringContainsString('unknown', $report);
    }
}
