<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\Project;
use App\Models\User;
use App\Services\ProjectInputs;
use App\Services\ProjectReceiptSubmissions;
use App\Services\ProjectSiteReadiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class FieldOfficerWorkspaceController extends Controller
{
    public function index(Request $request): View
    {
        $associations = $this->assignedAssociations($request->user('web'))
            ->with(['barangay.municipality', 'projects' => fn (HasMany $projects) => $projects->whereNull('archived_at')->orderBy('project_name')])
            ->orderBy('name')->get();

        $isDashboard = $request->routeIs('field-officer.index');
        $title = $isDashboard ? 'Dashboard' : 'Assigned Associations';
        // The verification panel is available after the site readiness migration.
        $showVerification = $isDashboard && Schema::hasColumns('project_sites', ['readiness', 'installation_completed_on']);
        $pendingSites = $showVerification ? DB::table('project_sites as site')
            ->join('projects as project', 'project.id', '=', 'site.project_id')
            ->whereIn('project.association_id', $associations->pluck('id'))
            ->whereNull('site.archived_at')->whereNull('project.archived_at')
            ->whereNotIn('project.implementation_status', ['Completed', 'Cancelled'])
            ->whereIn('site.readiness', ['pending', 'unverified'])->whereNotNull('site.installation_completed_on')
            ->orderBy('site.installation_completed_on')->orderBy('site.id')
            ->paginate(15, ['site.name', 'site.project_id', 'site.installation_completed_on', 'project.project_name'], 'verification_page')
            : null;

        return view('field-officer.index', compact('associations', 'title', 'pendingSites'));
    }

    public function show(Request $request, string $project): View
    {
        $project = Project::query()->whereNull('archived_at')->with('association')
            ->whereIn('association_id', $this->assignedAssociations($request->user('web'))->select('id'))->findOrFail($project);
        $visits = $project->monitoringVisits()->where('field_officer_id', $request->user('web')->id)
            ->orderByDesc('visit_date')->orderByDesc('id')->paginate(15);

        return view('field-officer.project', compact('project', 'visits'));
    }

    public function schedule(Request $request, string $project, ProjectInputs $inputs): View
    {
        $project = Project::query()->whereNull('archived_at')
            ->whereIn('association_id', $this->assignedAssociations($request->user('web'))->select('id'))->findOrFail($project);
        $activity = $request->validate([
            'activity' => ['nullable', 'integer', 'min:1'], 'receipt' => ['nullable', 'integer', 'min:1'],
            'submission' => ['nullable', 'integer', 'min:1'],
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

    private function assignedAssociations(User $user): Builder
    {
        abort_unless($user->is_active && $user->staff_role === 'field_officer', 403);

        return Association::query()->whereNull('archived_at')->whereHas('fieldAssignments', fn (Builder $query) => $query
            ->where('field_officer_id', $user->id)->currentOn(now('Asia/Manila')->toDateString()));
    }
}
