<?php

namespace App\Services;

use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\Project;
use App\Models\User;
use App\Support\ProjectSchema;

class AssociationDashboard
{
    public function __construct(private AssociationAccountAccess $access, private AssociationActivities $activities, private DashboardAttention $tasks) {}

    public function data(User $user, Membership $membership): array
    {
        $membership->loadMissing(['association.barangay.municipality', 'associationRole', 'officerTerms']);
        $association = $membership->association;
        $positions = $this->access->positions($membership);
        $today = now('Asia/Manila');
        $memberCount = $association->memberships()->currentOn($today->toDateString())->count();
        $officers = $this->officers($association->id);
        $projects = $projectCounts = collect();
        if (ProjectSchema::available()) {
            $visible = Project::query()->visibleTo($user)->where('association_id', $association->id);
            $projectCounts = (clone $visible)->groupBy('implementation_status')
                ->selectRaw('implementation_status, count(*) as total')->pluck('total', 'implementation_status');
            $projects = $visible->with('commodity:id,name')->orderByDesc('created_at')->orderBy('id')
                ->limit(3)->get(['id', 'project_name', 'commodity_id', 'implementation_status']);
        }

        return compact('membership', 'association', 'positions', 'today', 'memberCount', 'officers', 'projects', 'projectCounts')
            + ['attentionPages' => $this->tasks->forMember($user, $association->id)]
            + ['resolvedMembership' => $membership, 'actions' => $this->actions($user, $positions, $association->id)]
            + $this->activities->upcoming($association->id);
    }

    public function officers(string $association): array
    {
        $members = Membership::query()->where('association_id', $association)->currentOn(now('Asia/Manila')->toDateString())
            ->holdingPositions(AssociationPosition::OFFICER_CODES)->with(['associationRole', 'officerTerms'])
            ->orderBy('last_name')->orderBy('id')->get(['id', 'association_id', 'association_role_id', 'association_role_set',
                'position', 'first_name', 'middle_name', 'last_name', 'suffix']);
        $officers = [];
        foreach ($members as $member) {
            foreach ($this->access->positions($member) as $position) {
                $officers[$position][] = $member;
            }
        }

        return $officers;
    }

    private function actions(User $user, array $positions, string $association): array
    {
        $members = ['View Members', 'users', route('member.associations.roster', $association)];
        $projects = ['View Projects', 'folder-kanban', route('member.workspace.projects', ['association_id' => $association])];
        $schedule = ['View Schedule', 'calendar', route('member.workspace.schedules')];
        $applicants = ['View Applicants', 'users', route('membership-applications.index', $association)];
        $actions = [];
        foreach ($positions ?: ['member'] as $position) {
            $items = match ($position) {
                'president' => [['Schedule Meeting', 'calendar', route('member.meetings', $association)], $applicants, $members, $projects],
                'vice_president' => [$applicants, $members, $projects, $schedule],
                'secretary' => [['Manage Meetings', 'calendar', route('member.meetings', $association)],
                    ['Applicant Attendance', 'clipboard-check', route('membership-applications.attendance', $association)], $members, $projects],
                'treasurer' => [$projects, $members, $schedule, ['Project Status', 'clipboard-check', route('member.project-status.index')]],
                default => [['Submit Issue', 'bell', route('member.workspace.issues')], $members, $projects, $schedule],
            };
            foreach ($items as $item) {
                $actions[$item[0]] = $item;
            }
        }
        if ($this->access->coversVacancy($user, $association, AssociationPosition::Secretary)) {
            $actions['Manage Meetings'] = ['Manage Meetings', 'calendar', route('member.meetings', $association)];
            $actions['Applicant Attendance'] = ['Applicant Attendance', 'clipboard-check', route('membership-applications.attendance', $association)];
        }

        return $actions;
    }
}
