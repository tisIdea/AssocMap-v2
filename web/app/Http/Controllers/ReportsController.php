<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportRequest;
use App\Services\AuditRecorder;
use App\Services\Reporting\Analytics;
use App\Services\Reporting\Export;
use App\Services\Reporting\ReportDashboard;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ReportsController
{
    public function index(ReportRequest $request, Analytics $analytics, AuditRecorder $audit, ReportDashboard $dashboard)
    {
        $data = $analytics->build($request->user(), $request->validated());
        $workspace = $request->route('workspace');
        if (isset($data['limitMessage'])) {
            return response()->view('reports.index', $data + compact('workspace'), 422);
        }
        $data['dashboard'] = $dashboard->present($data);
        $response = response()->view('reports.index', $data + compact('workspace'));
        if ($request->integer('page', 1) === 1) {
            $audit->record('report.generated', after: ['report' => $data['filters']['report']], actor: $request->user());
        }

        return $response;
    }

    public function export(ReportRequest $request, Analytics $analytics, AuditRecorder $audit, Export $export)
    {
        $format = $request->route('format');
        $data = $analytics->build($request->user(), $request->validated());
        if (isset($data['limitMessage'])) {
            throw ValidationException::withMessages(['report' => $data['limitMessage']]);
        }
        $filters = $data['filters'];
        $report = $data['report'];
        $rows = count($report['rows']) + array_sum(array_map(fn ($s) => count($s['rows']), $report['sections']));
        if ($rows > 5000) {
            throw ValidationException::withMessages(['report' => 'Select a narrower period or project to export at most 5,000 rows.']);
        }
        $scope = ['Scope: '.$data['scope'], 'Generated: '.now('Asia/Manila')->format('Y-m-d H:i:s').' Asia/Manila',
            'From: '.($filters['from'] ?? 'Earliest'), 'Through: '.($filters['to'] ?? 'Latest'), 'Grouping: '.$filters['period'], 'Status: '.($filters['status'] ?? 'All')];
        foreach ($data['options'] as $key => $options) {
            $scope[] = ucfirst($key).': '.(isset($filters[$key]) ? preg_replace('/\s+/u', ' ', $options[$filters[$key]]) : 'All');
        }
        try {
            $bytes = $format === 'pdf' ? $export->pdf($report, implode("\n", $scope)) : $export->xlsx($report, implode("\n", $scope));
        } catch (Throwable) {
            Log::warning('Report renderer failed.', ['format' => $format]);

            return response('Could not generate the file. Narrow the filters or ask the administrator to check the export runtime.', 503);
        }
        $audit->record('report.exported', after: ['report' => $filters['report'], 'format' => $format], actor: $request->user());

        return response($bytes, 200, [
            'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="assocmap-'.$filters['report'].'.'.$format.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
