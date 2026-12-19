<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssociationReferenceRequest;
use App\Models\Association;
use App\Services\AssociationRegistrationReferences;
use App\Services\AssociationRosterPreview;
use App\Services\AssociationWorkflowAccess;
use App\Support\ProjectSchema;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FieldOfficerAssociationController extends Controller
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function show(Request $request, string $association, AssociationRosterPreview $rosterPreview): Response
    {
        $actor = $request->user('web');
        Gate::forUser($actor)->authorize('view', [Association::class, $association]);
        $record = $this->access->fieldOfficerAssociation($actor, $association)
            ->load('barangay.municipality', 'registrationReference');

        $today = now('Asia/Manila')->toDateString();
        $record->load('currentPresidentTerm.membership')
            ->loadCount(['memberships as member_count' => fn ($members) => $members->currentOn($today)]);
        $assignedAssociations = Association::query()->visibleTo($actor)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $projects = ProjectSchema::available()
            ? $record->projects()->whereNull('archived_at')->with('commodity:id,name')->orderBy('project_name')->get()
            : collect();
        $activeProjects = $projects->filter(fn ($project) => $project->acceptsMonitoring());
        $activeProjectCount = $activeProjects->count();
        $commodities = $activeProjects->pluck('commodity.name')->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
        $roster = $record->initial_roster_pending ? [] : $rosterPreview->preview($record, $today, $request->query('member_search'));

        return response()->view('field-officer.association', ['association' => $record] + compact(
            'assignedAssociations', 'projects', 'activeProjectCount', 'commodities',
        ) + $roster)->header('Cache-Control', 'no-store, private');
    }

    public function createRoster(Request $request, string $association): Response
    {
        $record = $this->access->fieldOfficerAssociation($request->user('web'), $association);
        abort_unless($record->initial_roster_pending, 409, 'The initial roster has already been imported.');

        return response()->view('field-officer.import-roster', ['association' => $record])->header('Cache-Control', 'no-store, private');
    }

    public function updateReference(AssociationReferenceRequest $request, string $association, AssociationRegistrationReferences $references): RedirectResponse
    {
        $actor = $request->user('web');
        $record = $this->access->fieldOfficerAssociation($actor, $association);
        $references->update($actor, $record, $request->validated());

        return redirect()->route('field-officer.associations.show', $record)->with('status', 'Registration reference saved.');
    }

    public function downloadReference(Request $request, string $association, AssociationRegistrationReferences $references): StreamedResponse
    {
        return $references->download($this->access->fieldOfficerAssociation($request->user('web'), $association));
    }
}
