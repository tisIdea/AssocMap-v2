<?php

namespace App\Services\Reporting;

use RuntimeException;

/** Renders only the rows already selected by the scoped reporting service. */
final class Export
{
    public function __construct(private readonly ?string $python = null) {}

    public function pdf(array $report, string $scope): string
    {
        return $this->render('pdf', $report, $scope);
    }

    public function xlsx(array $report, string $scope): string
    {
        return $this->render('xlsx', $report, $scope);
    }

    private function render(string $format, array $report, string $scope): string
    {
        $sections = [$this->section($report)];
        foreach ($report['sections'] ?? [] as $section) {
            $sections[] = $this->section($section);
        }
        $payload = [
            'version' => 'assocmap.export.v1',
            'format' => $format,
            'scope' => $scope,
            'sections' => $sections,
            'summary' => $report['summary'] ?? [],
            'notes' => $report['notes'] ?? [],
        ];
        $artifact = (new PythonRuntime)->run('export.py', $payload, $this->python);
        $signature = $format === 'pdf' ? '%PDF-' : 'PK';
        if (! str_starts_with($artifact, $signature)) {
            throw new RuntimeException('Report generation failed. Verify the Python runtime and try again.');
        }

        return $artifact;
    }

    private function section(array $section): array
    {
        $keys = array_keys($section['columns']);
        // Type dates by report field so an identifier that looks like a date stays text.
        $dateFields = ['date', 'start', 'end', 'loss', 'registered', 'last_received_on', 'follow_up', 'resolved_on'];
        // Numeric fields are named explicitly so IDs and text that resemble numbers stay literal.
        $numericFields = ['value', 'actual', 'target', 'original_kg', 'adjusted_kg', 'expected', 'variance', 'achievement',
            'amount', 'gross', 'expenses', 'net', 'approved', 'received', 'cumulative_received', 'remaining',
            'sites', 'days', 'median', 'open', 'resolved', 'cycles', 'below', 'priority', 'quantity', 'held', 'accepted_excess', 'sold', 'used', 'stocked', 'harvest', 'count', 'visits', 'losses', 'sales', 'revenue', 'expense', 'period_received'];

        return [
            'title' => $section['title'],
            'columns' => array_values($section['columns']),
            'date_columns' => array_keys(array_intersect($keys, $dateFields)),
            'numeric_columns' => array_keys(array_intersect($keys, $numericFields)),
            'rows' => array_values(array_map(
                static fn (array $row) => array_map(static fn ($key) => $row[$key] ?? null, array_keys($section['columns'])),
                $section['rows'],
            )),
        ];
    }
}
