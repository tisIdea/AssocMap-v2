<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class WorkspaceDirectory
{
    public function __construct(private AssociationWorkflowAccess $staff, private AssociationAccountAccess $accounts) {}

    public function records(User $actor, string $page, ?string $associationId = null): ?LengthAwarePaginator
    {
        $associations = $this->associationIds($actor);
        if ($associationId !== null) {
            $associations->whereKey($associationId);
            abort_unless($associations->exists(), 404);
        }

        $records = match ($page) {
            'reports', 'audit-log', 'gis' => null,
            'users' => $this->users(),
            'members' => $this->members($associations, $actor->staff_role === 'system_admin'),
            'association-officers' => $this->officers($associations),
            'member-applications' => $actor->staff_role === 'system_admin' ? null : $this->applications($actor, $associations),
            'projects', 'monitoring', 'issues' => $this->projects($actor, $associations, $page),
            'trainings', 'program-activities' => $this->activities($actor, $associations, $page === 'trainings'),
        };

        if ($associationId !== null) {
            $records?->appends(['association' => $associationId]);
        }

        return $records;
    }

    public function associationIds(User $actor): Builder
    {
        $query = Association::query()->whereNull('archived_at')->select('id');

        return match ($actor->staff_role) {
            'system_admin' => $query,
            'field_officer' => $query->whereIn('id', $this->staff->currentAssignments($actor)->select('association_id')),
            default => $query->whereIn('id', $this->accounts->memberships($actor)->select('association_id')),
        };
    }

    public function productionAssociations(User $actor, Builder $associations): Builder
    {
        return $actor->staff_role === null
            ? $associations->whereIn('id', $this->officerAssociations($actor, ['treasurer'])) : $associations;
    }

    private function users(): LengthAwarePaginator
    {
        return User::query()->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(25, ['id', 'first_name', 'last_name', 'staff_role', 'is_active'])
            ->through(fn (User $user) => [
                'title' => trim($user->first_name.' '.$user->last_name),
                'detail' => match ($user->staff_role) {
                    'system_admin' => 'System Administrator',
                    'field_officer' => 'Field Officer',
                    default => 'Association Member',
                },
                'status' => $user->is_active ? 'Active' : 'Inactive',
            ]);
    }

    private function members(Builder $associations, bool $admin): LengthAwarePaginator
    {
        return Membership::query()->whereIn('association_id', $associations)->currentOn(now('Asia/Manila')->toDateString())
            ->with('association:id,name')->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(25, ['id', 'association_id', 'first_name', 'middle_name', 'last_name'])
            ->through(fn (Membership $member) => [
                'title' => implode(' ', array_filter([$member->first_name, $member->middle_name, $member->last_name])),
                'detail' => $member->association->name,
                'url' => $admin ? route('admin.associations.members.edit', [$member->association_id, $member]) : null,
            ]);
    }

    private function officers(Builder $associations): LengthAwarePaginator
    {
        $today = now('Asia/Manila')->toDateString();

        return OfficerTerm::query()->join('memberships as roster', 'roster.id', '=', 'officer_terms.membership_id')
            ->join('associations', 'associations.id', '=', 'officer_terms.association_id')
            ->whereIn('officer_terms.association_id', $associations)
            ->whereIn('officer_terms.membership_id', Membership::query()->currentOn($today)->select('id'))->currentOn($today)
            ->orderBy('associations.name')->orderBy('officer_terms.position')->orderBy('officer_terms.id')
            ->paginate(25, ['roster.first_name', 'roster.last_name', 'officer_terms.position', 'associations.name as association_name'])
            ->through(fn (OfficerTerm $term) => [
                'title' => trim($term->first_name.' '.$term->last_name),
                'detail' => $term->association_name,
                'status' => str($term->position)->replace('_', ' ')->title()->toString(),
            ]);
    }

    private function applications(User $actor, Builder $associations): LengthAwarePaginator
    {
        if ($actor->staff_role === null) {
            $associations->whereIn('id', $this->officerAssociations($actor, ['president', 'vice_president']));
        }

        return $associations->addSelect('name')->orderBy('name')->orderBy('id')->paginate(25)
            ->through(fn (Association $association) => [
                'title' => $association->name,
                'url' => route('membership-applications.index', $association),
            ]);
    }

    private function projects(User $actor, Builder $associations, string $page): LengthAwarePaginator
    {
        if ($page === 'monitoring' && $actor->staff_role === null) {
            $associations->whereIn('id', $this->officerAssociations($actor, ['treasurer', 'secretary']));
        }
        $route = match ($page) {
            'monitoring' => $actor->staff_role === 'system_admin' ? 'projects.site-readiness' : 'projects.production',
            'issues' => 'projects.issues.index',
            default => $actor->staff_role === 'field_officer' ? 'field-officer.projects.show' : 'projects.issues.index',
        };

        return Project::query()->whereIn('association_id', $associations)->whereNull('archived_at')
            ->with('association:id,name')->orderBy('project_name')->orderBy('id')
            ->paginate(25, ['id', 'association_id', 'project_name', 'implementation_status', 'actual_start_date'])
            ->through(fn (Project $project) => [
                'title' => $project->project_name,
                'detail' => $project->association->name,
                'status' => $project->displayStatus(),
                'url' => route($route, $project),
            ]);
    }

    private function officerAssociations(User $actor, array $positions): Builder
    {
        return $this->accounts->memberships($actor)->whereExists(
            OfficerTerm::query()->currentOn(now('Asia/Manila')->toDateString())->whereIn('position', $positions)
                ->whereColumn('membership_id', 'memberships.id')->whereColumn('officer_terms.association_id', 'memberships.association_id')
                ->selectRaw('1')->toBase(),
        )->select('association_id');
    }

    private function activities(User $actor, Builder $associations, bool $trainingsOnly): LengthAwarePaginator
    {
        $activities = $this->scheduledRecords($associations, ProjectActivityType::Training);
        if (! $trainingsOnly) {
            $activities->unionAll($this->scheduledRecords($associations, ProjectActivityType::Delivery));
            if ($actor->staff_role === null) {
                $activities->unionAll($this->meetings($associations));
            }
        }

        return DB::query()->fromSub($activities, 'activities')->orderByDesc('activity_date')->orderBy('kind')->orderByDesc('id')
            ->paginate(25)->through(fn (object $activity) => [
                'title' => $activity->kind === 'deliveries' ? StockingMaterial::deliveryLabel($activity->title) : $activity->title,
                'detail' => $activity->association_name.' · '.$this->activityDate($activity),
                'status' => ucfirst($activity->status),
                'url' => $this->activityUrl($actor, $activity),
            ]);
    }

    private function scheduledRecords(Builder $associations, ProjectActivityType $type): QueryBuilder
    {
        $training = $type === ProjectActivityType::Training;
        $title = $training ? 'activity.title' : 'activity.item';
        $date = $type->completionDateColumn();

        return DB::table($type->value.' as activity')->join('projects', 'projects.id', '=', 'activity.project_id')
            ->join('associations', 'associations.id', '=', 'projects.association_id')
            ->whereIn('projects.association_id', clone $associations)->whereNull('projects.archived_at')
            ->when(! $training, fn (QueryBuilder $rows) => $rows->whereNull('activity.planned_delivery_id')->whereNull('activity.deferred_reason')
                ->where(fn (QueryBuilder $dated) => $dated->whereNotNull('activity.scheduled_on')->orWhereNotNull('activity.delivered_on')))
            ->select('activity.id', 'activity.project_id', 'projects.association_id', 'associations.name as association_name', 'activity.status', $title.' as title')
            ->selectRaw("cast(coalesce(activity.{$date}, activity.scheduled_on) as text) as activity_date")
            ->selectRaw('cast(? as text) as kind', [$training ? 'trainings' : 'deliveries']);
    }

    private function meetings(Builder $associations): QueryBuilder
    {
        return DB::table('association_meetings as activity')->join('associations', 'associations.id', '=', 'activity.association_id')
            ->whereIn('activity.association_id', clone $associations)
            ->select('activity.id')->selectRaw('cast(null as uuid) as project_id')
            ->addSelect('activity.association_id', 'associations.name as association_name', 'activity.status', 'activity.title')
            ->selectRaw("cast(activity.starts_at as text) as activity_date, 'meetings' as kind");
    }

    private function activityUrl(User $actor, object $activity): string
    {
        return match ($actor->staff_role) {
            'system_admin' => route('admin.projects.show', ['project' => $activity->project_id, 'records' => $activity->kind]).'#monitoring-records',
            'field_officer' => route('field-officer.projects.schedule', [
                'project' => $activity->project_id, 'type' => $activity->kind, 'activity' => $activity->id,
            ]),
            default => route('member.activities', [
                'association' => $activity->association_id, 'tab' => $activity->status === 'scheduled' ? 'upcoming' : 'completed',
            ]),
        };
    }

    private function activityDate(object $activity): string
    {
        return $activity->kind === 'meetings'
            ? Carbon::parse($activity->activity_date, 'UTC')->tz('Asia/Manila')->format('M j, Y, g:i A')
            : Carbon::parse($activity->activity_date, 'Asia/Manila')->format('M j, Y');
    }
}
