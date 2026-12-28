<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DevelopmentPreview;
use App\Services\ReportingPreview\Analytics;
use App\Services\ReportingPreview\Export;
use App\Services\ReportingPreview\PredictionEvaluation;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;
use RuntimeException;

final class ReportingPreviewController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless(defined('REPORTING_PREVIEW_SERVER') && REPORTING_PREVIEW_SERVER
            && DevelopmentPreview::available($request), 404);

        $tab = $request->query('tab', 'overview');
        abort_unless(is_string($tab) && in_array($tab, ['overview', 'reports', 'diagnostics', 'predictions', 'actions', 'timeline'], true), 404);
        try {
            $data = app(Analytics::class)->data($request->query(), $tab === 'predictions' && ! $request->has('export'));
        } catch (InvalidArgumentException $exception) {
            abort(422, $exception->getMessage());
        }

        $key = $request->query('report', 'comprehensive');
        abort_unless($tab !== 'reports' || (is_string($key) && isset($data['reports'][$key])), 404);
        if ($tab !== 'reports' && (! is_string($key) || ! isset($data['reports'][$key]))) {
            $key = 'comprehensive';
        }
        $filters = $data['filters'];
        $metadata = [
            'Scope' => match ($filters['role']) {
                'admin' => 'All associations · System Administrator',
                'field-officer' => 'Assigned associations · Field Officer',
                'member' => 'Own association · Association Member',
            },
            'Reporting period' => $filters['from'].' to '.$filters['to'],
            'Grouping' => ucfirst($filters['period']),
            'Generated (Asia/Manila)' => now('Asia/Manila')->format('Y-m-d H:i:s P'),
            'Units' => 'Quantity as labeled; currency PHP',
        ];
        foreach (['association', 'project', 'municipality', 'commodity'] as $filter) {
            $metadata[ucfirst($filter)] = $data['options'][$filter][$filters[$filter]] ?? 'All permitted';
        }

        $notes = [
            'production' => 'Actuals use harvest dates. Finalized cycles include effective harvests. Original estimates have no recorded weight basis, so variance is unavailable. Fresh and dry weights are separate.',
            'revenue' => 'Sales and expenses use their event dates and current verified status. Net is shown for association-funded cycles only.',
            'deliveries' => 'Current effective receipts replace corrected receipts. Balance equals approved quantity less receipts through the end date. A negative balance indicates excess received.',
            'issues' => 'Issues are selected by submission date. Resolution time is measured in calendar days. Status is evaluated through the end date.',
            'geography' => 'Current non-archived project sites are counted by their physical site municipality.',
            'follow-ups' => 'Suggestions use current records through the reporting cutoff. Confirm whether visit follow-ups already occurred.',
        ];
        $data['reports'][$key]['notes'] = array_values(array_filter([
            'Event-date reports use the current corrected and verified record state, which may differ from what was known at the end of the period.',
            $notes[$key] ?? null,
        ]));
        $metrics = $data['metrics'];
        $summaryKeys = match ($key) {
            'production', 'commodity' => ['harvested_kg' => 'Actual fresh harvest (kg)', 'target_kg' => 'Original estimate (kg; basis unspecified)'],
            'revenue' => ['gross_revenue' => 'Verified gross sales (PHP)', 'expenses' => 'Verified expenses (PHP)'],
            'projects', 'geography' => ['projects' => 'Projects in current scope', 'active_projects' => 'Ongoing projects'],
            'issues', 'follow-ups' => ['open_issues' => 'Open issues reported in period'],
            'visits' => ['visits' => 'Monitoring visits'],
            default => [],
        };
        $data['reports'][$key]['summary'] = [];
        foreach ($summaryKeys as $field => $label) {
            $data['reports'][$key]['summary'][] = [$label, $metrics[$field] ?? null];
        }
        if (in_array($key, ['deliveries', 'follow-ups'], true)) {
            $data['reports'][$key]['summary'][] = [$key === 'deliveries' ? 'Input items in selection' : 'Suggested follow-up items',
                count($data['reports'][$key]['rows'])];
        }

        if ($request->has('export')) {
            // The preview role is simulated; live exports must also authorize the authenticated user.
            abort_if($filters['role'] === 'member', 403);
            $format = $request->query('export');
            abort_unless($tab === 'reports' && is_string($key) && isset($data['reports'][$key])
                && in_array($format, ['pdf', 'xlsx'], true), 404);
            $scope = implode("\n", array_map(fn ($label, $value) => $label.': '.$value, array_keys($metadata), $metadata));
            try {
                $contents = app(Export::class)->{$format}($data['reports'][$key], $scope);
            } catch (RuntimeException $exception) {
                abort(503, 'Report export is temporarily unavailable. Verify the local Python reporting runtime and retry.');
            }

            $filename = $key === 'comprehensive' ? 'saad-report' : $key;

            return response($contents, 200, [
                'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="preview-'.$filename.'.'.$format.'"',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        // The saved artifact supplies a demo status only. Operational forecasts stay unavailable.
        $demoVerified = $tab === 'predictions' && app(PredictionEvaluation::class)->demoVerified();

        return response()->view('reporting-preview.index', compact('data', 'tab', 'metadata', 'demoVerified'))
            ->header('Cache-Control', 'private, no-store');
    }
}
