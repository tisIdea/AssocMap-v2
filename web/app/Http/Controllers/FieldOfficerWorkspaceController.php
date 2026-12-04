<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\Project;
use App\Models\User;
use App\Services\ProductionCycles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FieldOfficerWorkspaceController extends Controller
{
    public function index(Request $request): View
    {
        $associations = $this->assignedAssociations($request->user('web'))
            ->with(['barangay.municipality', 'projects' => fn (HasMany $projects) => $projects->whereNull('archived_at')->orderBy('project_name')])
            ->orderBy('name')->get();

        $title = $request->routeIs('field-officer.index') ? 'Dashboard' : 'Assigned Associations';

        return view('field-officer.index', compact('associations', 'title'));
    }

    public function show(Request $request, string $project): View
    {
        $project = Project::query()->whereNull('archived_at')->with('association')
            ->whereIn('association_id', $this->assignedAssociations($request->user('web'))->select('id'))->findOrFail($project);
        $visits = $project->monitoringVisits()->where('field_officer_id', $request->user('web')->id)
            ->orderByDesc('visit_date')->orderByDesc('id')->paginate(15);

        return view('field-officer.project', compact('project', 'visits'));
    }

    public function schedule(Request $request, string $project, ProductionCycles $cycles): View
    {
        $project = Project::query()->whereNull('archived_at')
            ->whereIn('association_id', $this->assignedAssociations($request->user('web'))->select('id'))->findOrFail($project);
        $type = $request->query('type') === 'trainings' ? 'trainings' : 'deliveries';
        $table = $type === 'trainings' ? 'project_trainings' : 'project_deliveries';
        $activities = DB::table($table)->where('project_id', $project->id);
        $selected = $request->filled('activity')
            ? (clone $activities)->where('id', $request->validate(['activity' => ['integer', 'min:1']])['activity'])->firstOrFail()
            : null;
        $records = $activities->orderByDesc('id')->paginate(20)->withQueryString();
        $cycleOptions = $type === 'deliveries' && $project->acceptsMonitoring() && $selected?->cycle_id === null
            ? $cycles->deliveryOptions($project) : collect();

        return view('field-officer.schedule', compact('project', 'type', 'selected', 'records', 'cycleOptions'));
    }

    private function assignedAssociations(User $user): Builder
    {
        abort_unless($user->is_active && $user->staff_role === 'field_officer', 403);

        return Association::query()->whereNull('archived_at')->whereHas('fieldAssignments', fn (Builder $query) => $query
            ->where('field_officer_id', $user->id)->currentOn(now('Asia/Manila')->toDateString()));
    }
}
