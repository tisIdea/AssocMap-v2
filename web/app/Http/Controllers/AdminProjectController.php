<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\Project;
use App\Services\Project\Finances;
use App\Services\ProjectActivityService;
use App\Services\ProjectInputs;
use App\Services\ProjectTrainingRecords;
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
            ? $activity->summary($actor, $project)
            : $activity->archivedSummary($actor, $project);
        // The old panel treats visits as a prerequisite and submits to the retired closure action.
        unset($summary['closure']);
        $section = $request->query('records');
        $section = in_array($section, ['visits', 'deliveries', 'trainings', 'harvests', 'sales', 'issues'], true) ? $section : 'visits';
        $saleFor = null;
        $harvest = $section === 'sales' && $request->filled('harvest')
            ? $project->harvests()->effective()->findOrFail($request->validate(['harvest' => ['required', 'uuid']])['harvest'])
            : null;
        $selected = in_array($section, ['deliveries', 'trainings'], true)
            ? $request->validate(['activity' => ['nullable', 'uuid']])['activity'] ?? null : null;
        if ($section === 'deliveries' && $selected !== null) {
            $selected = $inputs->inputId($project, $selected);
        }
        $records = $this->activityRecords($project, $section, $inputs, $selected, $harvest?->id);
        $receipts = collect();
        if ($section === 'deliveries') {
            $records->through($inputs->progress(...));
            if ($selected !== null) {
                $receipts = $inputs->receipts($project, $records->first(), staff: true);
            }
        }
        $sitesAvailable = $activeRecord && DB::getDriverName() === 'pgsql';
        $photosAvailable = Schema::hasTable('project_photos');
        $canRecord = $activeRecord && $project->acceptsMonitoring() && ! in_array($section, ['sales', 'harvests'], true);

        return view('admin.projects.show', compact('project', 'summary', 'records', 'section', 'sitesAvailable', 'photosAvailable', 'saleFor', 'canRecord', 'selected', 'receipts'));
    }

    private function activityRecords(Project $project, string $section, ProjectInputs $inputs, ?string $selected, ?string $harvestId): LengthAwarePaginator
    {
        $records = match ($section) {
            'visits' => $project->visits()->with('fieldOfficer:id,first_name,last_name')->orderByDesc('visit_date'),
            'deliveries' => $inputs->records($project),
            'trainings' => ProjectTrainingRecords::query($project->id)->orderByDesc('held_on'),
            'harvests' => $project->harvests()->effective()->select('project_harvests.*')->selectRaw("'kg' as unit")->orderByDesc('harvest_date'),
            'sales' => Finances::verifiedSales($project->id)
                ->when($harvestId !== null, fn ($sales) => $sales->where('harvest_id', $harvestId))
                ->with(['harvest' => fn ($harvest) => $harvest->select('id')->selectRaw("'kg' as unit")])->orderByDesc('sale_date'),
            'issues' => DB::table('project_issues')->where('project_id', $project->id)->select('project_issues.*', 'submitted_at as created_at'),
        };

        if ($selected !== null) {
            $records->where('id', $selected)->firstOrFail();
        }

        return $records->orderByDesc($section === 'sales' ? 'project_harvest_sales.id' : 'id')->paginate(10, page: $selected === null ? null : 1)->withQueryString()
            ->fragment('activity-records');
    }
}
