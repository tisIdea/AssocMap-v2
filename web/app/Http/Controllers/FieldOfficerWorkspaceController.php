<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\Project;
use App\Services\FieldOfficerDashboard;
use App\Services\Project\ProjectOverview;
use App\Services\ProjectInputs;
use App\Services\ProjectTrainingRecords;
use App\Support\ProjectSchema;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

class FieldOfficerWorkspaceController extends Controller
{
    public function dashboard(Request $request, FieldOfficerDashboard $dashboard): Response
    {
        try {
            $data = $dashboard->forOfficer($request->user('web'), $request->query('attention') === 'all');
        } catch (Throwable $error) {
            Log::error('Field Officer dashboard could not load.', [
                'exception' => $error::class,
                'code' => $error->getCode(),
                'location' => $error->getFile().':'.$error->getLine(),
            ]);

            return response()->view('field-officer.dashboard', ['dashboardUnavailable' => true], 500);
        }

        return response()->view('field-officer.dashboard', $data);
    }

    public function index(Request $request): View
    {
        $officer = $request->user('web');
        $today = now('Asia/Manila')->toDateString();
        $query = Association::query()->visibleTo($officer)->with('barangay.municipality', 'currentPresidentTerm.membership')
            ->withCount(['memberships as member_count' => fn ($members) => $members->currentOn($today)]);
        if (ProjectSchema::available()) {
            $query->withCount(['projects as active_projects_count' => fn ($projects) => $projects->activeForMonitoring()]);
        }
        $associations = $query->orderBy('name')->orderBy('id')->get();

        return view('field-officer.index', compact('associations', 'officer'));
    }

    public function show(Request $request, string $project, ProjectOverview $overview): View
    {
        $actor = $request->user('web');
        $project = Project::query()->visibleTo($actor)->findOrFail($project);

        $data = $overview->data($actor, $project, $request->query('tab'), $request->query('issue'));
        $data['associations'] = Association::query()->visibleTo($actor)
            ->orderBy('name')->orderBy('id')->get(['id', 'name']);

        return view('field-officer.project', $data);
    }

    public function schedule(Request $request, string $project, ProjectInputs $inputs): View
    {
        $project = Project::query()->visibleTo($request->user('web'))->findOrFail($project);
        $activity = $request->validate([
            'activity' => ['nullable', 'uuid'], 'receipt' => ['nullable', 'uuid'],
            'submission' => ['nullable', 'uuid'],
        ]);
        if ($request->query('type') !== 'trainings') {
            return $this->inputs($project, $activity, $inputs);
        }

        $activities = ProjectTrainingRecords::query($project->id);
        $selected = isset($activity['activity']) ? (clone $activities)->where('id', $activity['activity'])->firstOrFail() : null;
        $records = $activities->orderByDesc('activity_date')->orderByDesc('id')->paginate(20)->withQueryString();

        return view('field-officer.schedule', compact('project', 'selected', 'records'));
    }

    private function inputs(Project $project, array $activity, ProjectInputs $inputs): View
    {
        $plans = $inputs->records($project);
        $selected = isset($activity['activity'])
            ? $inputs->progress((clone $plans)->where('id', $inputs->inputId($project, $activity['activity']))->firstOrFail()) : null;
        $records = $plans->orderByDesc('id')->paginate(20)->withQueryString()->through($inputs->progress(...));
        $receipts = $selected ? $inputs->receipts($project, $selected, staff: true) : collect();
        abort_if(isset($activity['submission']) || (isset($activity['receipt']) && ! $receipts->contains('id', $activity['receipt'])), 404);

        return view('field-officer.inputs', compact('project', 'selected', 'records', 'receipts') + [
            'submissions' => collect(), 'evidence' => collect(), 'readySites' => collect(),
            'editReceipt' => null, 'submission' => null,
        ]);
    }
}
