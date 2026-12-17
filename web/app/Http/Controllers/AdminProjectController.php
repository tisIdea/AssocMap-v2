<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\Project;
use App\Services\ProjectActivityService;
use App\Services\ProjectInputs;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AdminProjectController extends Controller
{
    public function index(Request $request): View
    {
        $query = $request->query('q');
        $search = is_string($query) ? mb_substr(trim($query), 0, 100) : '';
        $openIssues = $request->query('attention') === 'open-issues';
        $activeOnly = $request->query('attention') === 'active';
        $associationId = $request->query('association_id');
        $associationFilter = is_string($associationId) && $associationId !== ''
            ? Association::query()->whereNull('archived_at')->findOrFail(
                $request->validate(['association_id' => ['required', 'uuid']])['association_id'],
                ['id', 'name'],
            )
            : null;

        $projects = Project::query()->with('association.barangay.municipality')
            ->when($openIssues, fn (Builder $query) => $query->withOpenIssues())
            ->when($activeOnly, fn (Builder $query) => $query->activeForMonitoring())
            ->when($associationFilter, fn (Builder $query, Association $association) => $query->where('association_id', $association->id))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->whereLike('project_code', "%{$search}%")->orWhereLike('project_name', "%{$search}%");
                });
            })
            ->orderByDesc('id')->paginate(15)->withQueryString();

        return view('admin.projects.index', compact('projects', 'search', 'openIssues', 'activeOnly', 'associationFilter'));
    }

    public function show(Request $request, string $project, ProjectActivityService $activity, ProjectInputs $inputs): View
    {
        $project = Project::query()->with(['association.barangay.municipality', 'commodity', 'approvalDocument', 'closingAdministrator'])
            ->findOrFail($project);
        $activeRecord = $project->archived_at === null && $project->association->archived_at === null;
        $actor = $request->user('web');
        $summary = $activeRecord
            ? $activity->summary($actor, $project, includeClosureReview: true)
            : $activity->archivedSummary($actor, $project);
        $section = $request->query('records');
        $section = in_array($section, ['visits', 'deliveries', 'trainings', 'harvests', 'sales', 'issues'], true) ? $section : 'visits';
        $saleFor = $section === 'sales' && $request->filled('harvest')
            ? $project->harvests()->findOrFail($request->validate(['harvest' => ['required', 'uuid']])['harvest'])
            : null;
        $selected = in_array($section, ['deliveries', 'trainings'], true)
            ? $request->validate(['activity' => ['nullable', 'uuid']])['activity'] ?? null : null;
        $records = $this->monitoringRecords($project, $section, $inputs, $selected);
        $receipts = collect();
        if ($section === 'deliveries') {
            $records->through($inputs->progress(...));
            if ($selected !== null) {
                $receipts = $inputs->receipts($project, $records->first(), withPhotos: true);
            }
        }
        $sitesAvailable = $activeRecord && DB::getDriverName() === 'pgsql';
        $photosAvailable = Schema::hasTable('project_photos');
        $canRecord = $activeRecord && $project->acceptsMonitoring();

        return view('admin.projects.show', compact('project', 'summary', 'records', 'section', 'sitesAvailable', 'photosAvailable', 'saleFor', 'canRecord', 'selected', 'receipts'));
    }

    private function monitoringRecords(Project $project, string $section, ProjectInputs $inputs, ?string $selected): LengthAwarePaginator
    {
        $records = match ($section) {
            'visits' => $project->monitoringVisits()->with('fieldOfficer:id,first_name,last_name')->orderByDesc('visit_date'),
            'deliveries' => $inputs->records($project),
            'trainings' => DB::table('project_trainings')->where('project_id', $project->id)->orderByDesc('held_on')
                ->select('project_trainings.*')->selectSub(fn ($attendance) => $attendance->from('training_attendance')
                ->whereColumn('training_id', 'project_trainings.id')->selectRaw('COUNT(*)'), 'attendee_count'),
            'harvests' => $project->harvests()->orderByDesc('harvest_date'),
            'sales' => $project->harvestSales()->with('harvest:id,unit')->orderByDesc('sale_date'),
            'issues' => DB::table('project_issues')->where('project_id', $project->id),
        };

        if ($selected !== null) {
            $records->where('id', $selected)->firstOrFail();
        }

        return $records->orderByDesc($section === 'sales' ? 'project_harvest_sales.id' : 'id')->paginate(10, page: $selected === null ? null : 1)->withQueryString()
            ->fragment('monitoring-records');
    }
}
