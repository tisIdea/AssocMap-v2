<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

// Restricts project history to an active administrator and the requested project.
class AdminProjectHistoryController extends Controller
{
    public function __invoke(Request $request, string $project): View
    {
        $actor = $request->user('web');
        abort_unless($actor?->exists && $actor->is_active && $actor->staff_role === 'system_admin', 403);
        $record = Project::query()->findOrFail($project);
        // Resolve only existing related records through their authoritative project relationship.
        $related = [
            'project_site' => 'project_sites', 'project_photo' => 'project_photos',
            'project_delivery' => 'project_deliveries', 'project_training' => 'project_trainings',
            'production_cycle' => 'project_production_cycles', 'project_harvest' => 'project_harvests',
            'project_visit' => 'project_monitoring_visits', 'project_issue' => 'project_issues',
            'project_issue_report' => 'project_issue_reports',
        ];
        $available = array_filter($related, fn (string $table) => Schema::hasTable($table));
        $entries = DB::table('audit_logs')->where(function ($scope) use ($record, $available): void {
            $scope->where(fn ($query) => $query->where('subject_type', 'project')->where('subject_id', (string) $record->id));
            foreach ($available as $type => $table) {
                $scope->orWhere(fn ($query) => $query->where('subject_type', $type)->whereExists(
                    fn ($subquery) => $subquery->selectRaw('1')->from($table)
                        ->where($table.'.project_id', $record->id)
                        ->whereRaw("CAST({$table}.id AS TEXT) = audit_logs.subject_id")
                ));
            }
            foreach (['project_harvest_sale' => 'project_harvest_sales', 'project_harvest_use' => 'project_harvest_uses'] as $type => $table) {
                if (! Schema::hasTable($table) || ! Schema::hasTable('project_harvests')) {
                    continue;
                }
                $scope->orWhere(fn ($query) => $query->where('subject_type', $type)->whereExists(
                    fn ($subquery) => $subquery->selectRaw('1')->from($table)
                        ->join('project_harvests', 'project_harvests.id', '=', $table.'.harvest_id')
                        ->where('project_harvests.project_id', $record->id)
                        ->whereRaw("CAST({$table}.id AS TEXT) = audit_logs.subject_id")
                ));
            }
        })
            ->select(['occurred_at', 'event', 'outcome', 'actor_name', 'actor_role', 'old_values', 'new_values'])
            ->orderByDesc('occurred_at')->orderByDesc('id')->simplePaginate(25);

        return view('admin.projects.history', compact('record', 'entries'));
    }
}
