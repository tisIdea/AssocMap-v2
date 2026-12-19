<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\Project;
use App\Services\FieldOfficerDashboard;
use App\Services\ProjectInputs;
use App\Services\ProjectReceiptSubmissions;
use App\Services\ProjectSiteReadiness;
use App\Support\ProjectSchema;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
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

    public function show(Request $request, string $project): View
    {
        $project = Project::query()->visibleTo($request->user('web'))->with('association')->findOrFail($project);
        $visits = $project->visits()->where('field_officer_id', $request->user('web')->id)
            ->orderByDesc('visit_date')->orderByDesc('id')->paginate(15);

        return view('field-officer.project', compact('project', 'visits'));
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

        $activities = DB::table('project_trainings')->where('project_id', $project->id)->select('project_trainings.*')
            ->selectSub(DB::table('training_attendance')->selectRaw('count(*)')->whereColumn('training_id', 'project_trainings.id'), 'attendee_count');
        $selected = isset($activity['activity']) ? (clone $activities)->where('id', $activity['activity'])->firstOrFail() : null;
        $records = $activities->orderByDesc('id')->paginate(20)->withQueryString();

        return view('field-officer.schedule', compact('project', 'selected', 'records'));
    }

    private function inputs(Project $project, array $activity, ProjectInputs $inputs): View
    {
        $plans = $inputs->records($project);
        $selected = isset($activity['activity'])
            ? $inputs->progress((clone $plans)->where('project_deliveries.id', $activity['activity'])->firstOrFail()) : null;
        $records = $plans->orderByDesc('id')->paginate(20)->withQueryString()->through($inputs->progress(...));
        $receipts = $selected ? $inputs->receipts($project, $selected, withPhotos: true) : collect();
        $submissions = $selected ? ProjectReceiptSubmissions::forPlan($project, $selected->id)
            ->whereNull('confirmed_delivery_id')->orderBy('id')->get(['id', 'receiver_name', 'submitted_at']) : collect();
        $submission = isset($activity['submission']) ? $submissions->firstWhere('id', $activity['submission']) : null;
        abort_if(isset($activity['submission']) && $submission === null, 404);
        $evidence = $submission ? ProjectReceiptSubmissions::photos($submission->id)->orderBy('position')->get(['id', 'position']) : collect();
        $editReceipt = isset($activity['receipt']) ? $receipts->firstWhere('id', $activity['receipt']) : null;
        abort_if(isset($activity['receipt']) && $editReceipt === null, 404);
        $readySites = ProjectSiteReadiness::sites($project)->where('readiness', 'ready')->orderBy('name')->get(['id', 'name']);

        return view('field-officer.inputs', compact(
            'project', 'selected', 'records', 'receipts', 'editReceipt', 'readySites', 'submissions', 'submission', 'evidence'
        ));
    }
}
