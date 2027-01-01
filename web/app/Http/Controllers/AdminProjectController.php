<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProjectDirectoryRequest;
use App\Models\Project;
use App\Services\Project\Finances;
use App\Services\Project\ProjectDirectory;
use App\Services\Project\ProjectOverview;
use App\Services\ProjectInputs;
use App\Services\ProjectTrainingRecords;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminProjectController extends Controller
{
    public function index(ProjectDirectoryRequest $request, ProjectDirectory $directory): View
    {
        return view('admin.projects.index', $directory->data($request->user('web'), $request->validated()));
    }

    public function show(Request $request, string $project, ProjectOverview $overview, ProjectInputs $inputs): View
    {
        $actor = $request->user('web');
        $project = Project::query()->visibleTo($actor)->findOrFail($project);
        $section = $request->query('records');
        if ($section === null || $request->has('tab')) {
            return view('admin.projects.show', $overview->data($actor, $project, $request->query('tab'), $request->query('issue')));
        }

        abort_unless($actor->can('view', $project), 404);
        $section = in_array($section, ['visits', 'deliveries', 'trainings', 'harvests', 'sales', 'issues'], true) ? $section : 'visits';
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
                $receipts = $inputs->receipts($project, $records->getCollection()->first(), staff: true);
            }
        }

        return view('admin.projects.legacy-records', compact('project', 'records', 'section', 'selected', 'receipts'));
    }

    private function activityRecords(Project $project, string $section, ProjectInputs $inputs, ?string $selected, ?string $harvestId): LengthAwarePaginator
    {
        $records = match ($section) {
            'visits' => $project->visits()->with('fieldOfficer:id,first_name,last_name')->orderByDesc('visit_date'),
            'deliveries' => $inputs->records($project),
            'trainings' => ProjectTrainingRecords::query($project->id)->orderByDesc('activity_date'),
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
