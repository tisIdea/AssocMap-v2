<?php

namespace App\Services;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\FieldAssignment;
use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\Project;
use App\Models\User;
use App\Services\Project\ProjectStatusGuard;
use App\Support\ProjectSchema;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class WorkspaceDirectory
{
    public function __construct(
        private AssociationAccountAccess $accounts,
        private WorkspaceProjectEvents $events,
        private ProjectStatusGuard $statusGuard,
    ) {}

    public function records(User $actor, string $page, ?string $associationId = null): ?LengthAwarePaginator
    {
        $associations = $this->associationIds($actor);
        if ($associationId !== null) {
            $associations->whereKey($associationId);
            abort_unless($associations->exists(), 404);
        }

        $records = match ($page) {
            'reports', 'audit-log', 'gis' => null,
            'members' => $this->members($associations, $actor->staff_role === 'system_admin'),
            'association-officers' => $this->officers($associations),
            'member-applications' => $actor->staff_role === 'system_admin' ? null : $this->applications($actor, $associations),
            'projects', 'monitoring', 'visits', 'issues' => $this->projects($actor, $associations, $page),
            'trainings', 'program-activities' => $this->activities($actor, $associations, $page === 'trainings'),
        };

        if ($associationId !== null) {
            $records?->appends(['association' => $associationId]);
        }

        return $records;
    }

    public function timeline(User $actor, array $validated): array
    {
        unset($validated['page']);
        $filters = array_filter($validated, static fn ($value) => $value !== null && $value !== '');
        $scope = $this->associationIds($actor);
        $associations = (clone $scope)->select('id', 'name')->orderBy('name')->orderBy('id')->pluck('name', 'id');
        if (isset($filters['association'])) {
            abort_unless($associations->has($filters['association']), 404);
            $scope->whereKey($filters['association']);
        }

        $projects = Project::query()->whereIn('association_id', clone $scope)->whereNull('archived_at')
            ->orderBy('project_name')->orderBy('id')->get(['id', 'project_name', 'association_id']);
        if (isset($filters['project'])) {
            $project = $projects->find($filters['project']);
            abort_if($project === null, 404);
            $scope->whereKey($project->association_id);
        }

        $production = $this->productionAssociations($actor, clone $scope);
        $types = ['deliveries' => 'Delivery receipt', 'trainings' => 'Training'];
        if ($actor->staff_role !== null || (clone $production)->exists()) {
            $types += ['cycle' => 'Production cycle', 'harvest' => 'Harvest'];
        }
        abort_if(isset($filters['type']) && ! isset($types[$filters['type']]), 404);
        $rows = $this->events->timeline($scope, $production, $filters);

        return compact('associations', 'projects', 'types', 'filters', 'rows');
    }

    public function associationIds(User $actor): Builder
    {
        return Association::query()->visibleTo($actor)->select('associations.id');
    }

    public function productionAssociations(User $actor, Builder $associations): Builder
    {
        return $actor->staff_role === null
            ? $associations->whereIn('id', $this->officerAssociations($actor, ['treasurer'])) : $associations;
    }

    public function users(User $actor, array $filters): array
    {
        $counts = User::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $query = User::query();
        foreach (['role', 'status'] as $key) {
            if (isset($filters[$key])) {
                $query->where($key, $filters[$key]);
            }
        }
        if (isset($filters['q'])) {
            $pattern = '%'.addcslashes($filters['q'], '\\%_').'%';
            $query->where(fn (Builder $names) => $names->whereLike('email', $pattern)
                ->orWhereRaw("concat_ws(' ', first_name, nullif(middle_name,''), last_name) ilike ?", [$pattern])
                ->orWhereRaw("concat_ws(' ', first_name, last_name) ilike ?", [$pattern]));
        }
        $enabled = $actor->supportsAccountManagement();
        $columns = ['id', 'first_name', 'middle_name', 'last_name', 'email', 'role', 'status', 'created_at', 'activation_rejected_at'];
        if ($enabled) {
            $columns[] = 'admin_suspended_by';
            $columns[] = 'access_version';
        }
        $rows = $query->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(10, $columns, 'page', (int) ($filters['page'] ?? 1))
            ->appends($filters);
        $ids = $rows->pluck('id');
        $today = now('Asia/Manila')->toDateString();
        $members = Membership::query()->whereIn('user_id', $ids)->currentOn($today)
            ->with(['association:id,name', 'associationRole', 'officerTerms'])
            ->get(['id', 'user_id', 'association_id', 'association_role_id', 'association_role_set', 'position'])->groupBy('user_id');
        $assignments = FieldAssignment::query()->whereIn('field_officer_id', $ids)->endingAfter($today)
            ->with('association:id,name')->orderBy('starts_on')->get()->groupBy('field_officer_id');
        $officers = $assignments->isEmpty() ? collect() : User::query()->where('role', AccountRole::FieldOfficer)
            ->where('status', AccountStatus::Active)->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'email']);
        $roles = ['admin' => 'System Administrator', 'field_officer' => 'Field Officer', 'association_member' => 'Association Member'];
        foreach ($rows as $account) {
            $account->setRelation('coverage', $assignments->get($account->id, collect()));
            $account->display_name = trim(implode(' ', array_filter([$account->first_name, $account->middle_name, $account->last_name]))) ?: 'Invited user';
            $memberships = $account->role === AccountRole::AssociationMember ? $members->get($account->id, collect()) : collect();
            $account->association_roles = $memberships->map(function (Membership $member) {
                $positions = $this->accounts->positions($member) ?: [Membership::MEMBER];

                return implode(', ', array_map(fn (string $code) => AssociationPosition::from($code)->label(), $positions));
            })->all();
            $account->affiliations = match ($account->role) {
                AccountRole::Admin => [],
                AccountRole::FieldOfficer => $account->coverage->filter(fn ($period) => $period->starts_on->toDateString() <= $today)
                    ->pluck('association.name')->all(),
                AccountRole::AssociationMember => $memberships->pluck('association.name')->all(),
            };
        }

        return compact('counts', 'rows', 'roles', 'filters', 'enabled', 'officers', 'today') + ['statuses' => AccountStatus::cases()];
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
            'visits' => 'field-officer.projects.show',
            'issues' => $actor->staff_role === null ? 'member.projects.show' : 'projects.issues.index',
            default => $actor->staff_role === 'field_officer' ? 'field-officer.projects.show' : 'projects.issues.index',
        };

        $projects = Project::query()->whereIn('association_id', $associations)->whereNull('archived_at')
            ->with('association:id,name')->orderBy('project_name')->orderBy('id')
            ->paginate(25, ['id', 'association_id', 'project_name', 'project_code', 'implementation_status', 'actual_start_date']);

        if ($route === 'member.projects.show') {
            $preview = DevelopmentPreview::enabled(request());

            return $projects->through(fn (Project $project) => [
                'project' => $project,
                'canReport' => ! $preview && $this->statusGuard->allows($project, 'issue'),
            ]);
        }

        return $projects->through(fn (Project $project) => [
            'title' => $project->project_name,
            'detail' => $project->association->name,
            'status' => $project->workflow_status->value,
            'url' => route($route, $page === 'visits' ? ['project' => $project, 'tab' => $page] : $project),
        ]);
    }

    private function officerAssociations(User $actor, array $positions): Builder
    {
        return $this->accounts->memberships($actor)->holdingPositions($positions)->select('memberships.association_id');
    }

    private function activities(User $actor, Builder $associations, bool $trainingsOnly): LengthAwarePaginator
    {
        $activities = $this->activityRows($this->events->trainingEvents($associations), 'training');
        if (! $trainingsOnly) {
            $activities->unionAll($this->activityRows($this->events->deliveryEvents($associations), 'receipt'));
            if ($actor->staff_role === null && ProjectSchema::meetingsAvailable()) {
                $activities->unionAll($this->meetings($associations));
            }
        }

        return DB::query()->fromSub($activities, 'activities')->orderByDesc('activity_date')->orderBy('kind')->orderByDesc('id')
            ->paginate(25)->through(fn (object $activity) => [
                'title' => $activity->kind === 'deliveries' ? StockingMaterial::deliveryLabel($activity->title) : $activity->title,
                'detail' => $activity->association_name.' · '.$this->activityDate($activity),
                'status' => $activity->kind === 'trainings'
                    ? ProjectTrainingRecords::label($activity->status, $activity->activity_date) : ucfirst($activity->status),
                'url' => $this->activityUrl($actor, $activity),
            ]);
    }

    private function activityRows(QueryBuilder $query, string $alias): QueryBuilder
    {
        return DB::query()->fromSub($query, $alias)
            ->select('id', 'project_id', 'association_id', 'association_name', 'status', 'title', 'activity_date', 'kind');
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
        if ($activity->kind === 'trainings') {
            $workspace = match ($actor->staff_role) {
                'system_admin' => 'admin',
                'field_officer' => 'field-officer',
                default => 'member',
            };

            return route("$workspace.workspace.schedules", ['training' => $activity->id, 'date' => $activity->activity_date, 'type' => 'trainings']);
        }

        return match ($actor->staff_role) {
            'system_admin' => route('admin.projects.show', ['project' => $activity->project_id, 'records' => $activity->kind]).'#activity-records',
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
