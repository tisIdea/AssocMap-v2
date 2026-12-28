<?php

namespace Tests\Unit;

use App\Services\ReportingPreview\Export;
use App\Services\ReportingPreview\Fixture;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

final class ReportingPreviewExportTest extends TestCase
{
    public function test_preview_exports_preserve_filtered_rows_and_label_synthetic_data(): void
    {
        $report = [
            'title' => 'Production report',
            'columns' => ['project' => 'Project', 'kg' => 'Harvest kg'],
            'rows' => [['project' => '=Synthetic project', 'kg' => 42.5]],
            'sections' => [[
                'title' => 'Harvest records',
                'columns' => ['type' => 'Type', 'amount' => 'Quantity'],
                'rows' => [['type' => 'Fresh', 'amount' => 20]],
            ]],
        ];
        $export = new Export;
        $scope = "Member | 2026-01-01 to 2026-12-31\nGenerated: 2026-12-27 (Asia/Manila)";
        $pdf = $export->pdf($report, $scope);
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('/Lang (en)', $pdf);
        $this->assertStringContainsString('LOCAL PREVIEW - SYNTHETIC DATA', $pdf);
        $this->assertStringContainsString('42.5', $pdf);
        $this->assertStringContainsString('Harvest records', $pdf);
        $this->assertStringContainsString('Generated: 2026-12-27', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);

        $path = tempnam(dirname(Fixture::path()), 'test-export-');
        try {
            file_put_contents($path, $export->xlsx($report, $scope));
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $metadata = $zip->getFromName('xl/worksheets/sheet1.xml');
            $properties = $zip->getFromName('docProps/core.xml');
            $sheet = $zip->getFromName('xl/worksheets/sheet2.xml');
            $details = $zip->getFromName('xl/worksheets/sheet3.xml');
            $this->assertNotFalse($zip->locateName('xl/media/image1.png'));
            $zip->close();
            $this->assertStringContainsString('LOCAL PREVIEW - SYNTHETIC DATA', $metadata);
            $this->assertStringContainsString('<dc:language>en</dc:language>', $properties);
            $this->assertStringContainsString('=Synthetic project', $sheet);
            $this->assertMatchesRegularExpression('/<c\b[^>]*r="B2"[^>]*t="n"[^>]*><v>42\.5<\/v><\/c>/', $sheet);
            $this->assertStringNotContainsString('<f>', $sheet);
            $this->assertStringContainsString('2026-12-27', $metadata);
            $this->assertStringContainsString('Harvest records', $metadata);
            $this->assertStringContainsString('<v>20</v>', $details);
        } finally {
            unlink($path);
        }
    }

    public function test_unavailable_runtime_fails_without_returning_an_artifact(): void
    {
        $export = new Export(__DIR__.'/missing-python.exe');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Local Python reporting runtime is unavailable.');
        $export->pdf(['title' => 'Report', 'columns' => ['value' => 'Value'], 'rows' => []], 'Member');
    }

    public function test_large_decimal_is_preserved_in_pdf_and_excel_as_exact_text(): void
    {
        $report = [
            'title' => 'Delivery report',
            'columns' => ['project' => 'Project', 'remaining' => 'Balance'],
            'rows' => [['project' => 'Synthetic', 'remaining' => '9999999999999.999'],
                ['project' => 'Small', 'remaining' => '123.456']],
        ];
        $export = new Export;
        $this->assertStringContainsString('9999999999999.999', $export->pdf($report, 'Synthetic scope'));
        $path = tempnam(sys_get_temp_dir(), 'report-');
        try {
            file_put_contents($path, $export->xlsx($report, 'Synthetic scope'));
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $sheet = $zip->getFromName('xl/worksheets/sheet2.xml');
            $zip->close();
            $this->assertStringContainsString('9999999999999.999', $sheet);
            $this->assertMatchesRegularExpression('/<c\b[^>]*r="B2"[^>]*t="inlineStr"/', $sheet);
            $this->assertMatchesRegularExpression('/<c\b[^>]*r="B3"[^>]*t="n"[^>]*><v>123\.456<\/v>/', $sheet);
        } finally {
            unlink($path);
        }
    }
}
