<?php

namespace App\Http\Controllers;

use App\Models\Association;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FieldOfficerWorkspaceController extends Controller
{
    public function index(Request $request): View
    {
        $associations = $this->assignedAssociations($request->user('web'))
            ->with(['barangay.municipality', 'projects' => fn (HasMany $projects) => $projects->whereNull('archived_at')->orderBy('project_name')])
            ->orderBy('name')->get();

        return view('field-officer.index', compact('associations'));
    }

    public function show(Request $request, string $project): View
    {
        $project = Project::query()->whereNull('archived_at')->with('association')
            ->whereIn('association_id', $this->assignedAssociations($request->user('web'))->select('id'))->findOrFail($project);
        $visits = $project->monitoringVisits()->where('field_officer_id', $request->user('web')->id)
            ->orderByDesc('visit_date')->orderByDesc('id')->paginate(15);

        return view('field-officer.project', compact('project', 'visits'));
    }

    private function assignedAssociations(User $user): Builder
    {
        abort_unless($user->is_active && $user->staff_role === 'field_officer', 403);

        return Association::query()->whereNull('archived_at')->whereHas('fieldAssignments', fn (Builder $query) => $query
            ->where('field_officer_id', $user->id)->currentOn(now('Asia/Manila')->toDateString()));
    }
}
