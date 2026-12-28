<?php

namespace App\Services;

use App\Http\Requests\ProjectTrainingListRequest;
use App\Http\Requests\ScheduleRequest;
use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\Project\TrainingSchedule;
use App\Support\ProjectSchema;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class TrainingCalendar
{
    public const TYPES = [
        'trainings' => 'Training', 'deliveries' => 'Received deliveries', 'meetings' => 'Meetings',
        'visits' => 'Monitoring visits', 'installations' => 'Installation milestones',
        'inspections' => 'Unit inspections', 'cycle' => 'Production cycle starts', 'harvest' => 'Harvests',
    ];

    public function __construct(
        private WorkspaceProjectEvents $events,
        private WorkspaceDirectory $directory,
        private AssociationAccountAccess $accounts,
    ) {}

    public function data(ScheduleRequest $request, User $actor): array
    {
        $filters = array_filter($request->validated());
        $scope = $this->directory->associationIds($actor);
        $associations = Association::query()->whereIn('id', clone $scope)->orderBy('name')->get(['id', 'name']);
        $staff = $actor->staff_role !== null;
        abort_if(! $staff && $associations->count() !== 1, 404);
        if (isset($filters['association'])) {
            abort_unless($associations->contains('id', $filters['association']), 404);
            $scope->whereKey($filters['association']);
        }
        $projects = Project::query()->whereIn('association_id', clone $scope)->whereNull('archived_at')
            ->orderBy('project_name')->orderBy('id')->get(['id', 'association_id', 'project_name', 'implementation_status']);
        $project = isset($filters['project']) ? $projects->firstWhere('id', $filters['project']) : null;
        abort_if(isset($filters['project']) && $project === null, 404);
        $production = $this->directory->productionAssociations($actor, clone $scope);
        $types = self::TYPES;
        $manageMeetings = null;
        if (! ProjectSchema::meetingsAvailable()) {
            unset($types['meetings']);
        }
        if (! $staff) {
            $association = $associations->sole()->id;
            unset($types['inspections']);
            if (! (clone $production)->exists()) {
                unset($types['cycle'], $types['harvest']);
            }
            $secretary = $this->accounts->projectDutyMemberships($actor, AssociationPosition::Secretary)
                ->where('association_id', $association)->exists();
            if (! $secretary) {
                unset($types['installations']);
            }
            if (isset($types['meetings']) && ($secretary || $this->accounts->canActAs($actor, $association, 'president'))) {
                $manageMeetings = route('member.meetings', $association);
            }
        }
        $type = $filters['type'] ?? 'all';
        abort_if($type !== 'all' && ! isset($types[$type]), 404);
        abort_if(isset($filters['training']) && ! in_array($type, ['all', 'trainings'], true), 404);
        $write = $staff && TrainingSchedule::writesAvailable($request);
        $detail = isset($filters['training']) ? $this->detail($scope, $filters['training'], $project, $staff) : null;
        $filters['date'] ??= $detail?->activity_date;
        $calendar = $this->events->schedule($actor, $scope, $production, $types, $filters);
        $earliest = $calendar['today']->addDays(7)->toDateString();
        $agenda = $calendar['events']->flatten(1);
        unset($filters['training'], $filters['view'], $filters['date']);

        return $calendar + compact('associations', 'projects', 'project', 'filters', 'types', 'manageMeetings', 'detail', 'write', 'earliest', 'agenda');
    }

    public function projectList(ProjectTrainingListRequest $request, User $actor, Project $project): array
    {
        $filters = array_filter($request->validated(), fn ($value) => $value !== null);
        $staff = $actor->can('manageTraining', $project);
        $write = $staff && $project->workflow_status !== ProjectStatus::Completed && TrainingSchedule::writesAvailable($request);
        $canCreate = $write && $project->workflow_status !== ProjectStatus::Suspended;
        $today = CarbonImmutable::today(TrainingSchedule::ZONE);
        $earliest = $today->addDays(7)->toDateString();
        $detail = isset($filters['training'])
            ? $this->detail($this->directory->associationIds($actor), $filters['training'], $project, $staff) : null;
        $page = (int) ($filters['page'] ?? 1);
        $filters = Arr::except($filters, ['training', 'page']);

        return ProjectTrainingRecords::page($project->id, $today->toDateString(), $filters, $page)
            + compact('filters', 'detail', 'write', 'canCreate', 'earliest');
    }

    private function detail(Builder $scope, string $training, ?Project $project, bool $staff): object
    {
        $source = DB::table('project_trainings as activity')->join('projects', 'projects.id', '=', 'activity.project_id')
            ->join('associations', 'associations.id', '=', 'projects.association_id')
            ->whereNull('projects.archived_at')->whereIn('projects.association_id', clone $scope)->where('activity.id', $training)
            ->when($project, fn ($query) => $query->where('projects.id', $project->id));
        $query = ProjectTrainingRecords::records($source)
            ->addSelect('associations.name as association_name', 'projects.project_name', 'projects.implementation_status');
        if ($staff && ProjectSchema::trainingSchedulingAvailable()) {
            $query->leftJoin('users as canceller', 'canceller.id', '=', 'activity.cancelled_by')
                ->addSelect('activity.cancellation_reason', 'activity.cancelled_at', 'canceller.first_name', 'canceller.last_name');
        }
        $detail = $query->firstOrFail();
        $start = $detail->status === 'scheduled' ? TrainingSchedule::start($detail) : null;
        $now = now(TrainingSchedule::ZONE);
        $detail->label = ProjectTrainingRecords::label($detail->status, $detail->activity_date);
        $detail->time = $detail->scheduled_time ? substr($detail->scheduled_time, 0, 5) : null;
        $detail->display_time = $detail->time ? CarbonImmutable::parse($detail->activity_date.' '.$detail->time, TrainingSchedule::ZONE)->format('g:i A') : null;
        $detail->cancellation_locked = $detail->status === 'scheduled' && $detail->activity_date === $now->toDateString();
        $readOnly = $detail->implementation_status === ProjectStatus::Completed->value;
        $detail->can_edit = $staff && ! $readOnly && $start?->gt($now);
        $detail->can_cancel = $staff && ! $readOnly && $start && $detail->activity_date > $now->toDateString();

        return $detail;
    }
}
