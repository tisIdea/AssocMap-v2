<?php

namespace App\Services;

use App\Models\ProductionCycleStatus;
use App\Models\ProjectHarvest;
use App\Models\User;
use App\Support\ProjectSchema;
use Carbon\CarbonImmutable;
use Carbon\WeekDay;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class WorkspaceProjectEvents
{
    private const TIMEZONE = 'Asia/Manila';

    public function schedule(User $actor, EloquentBuilder $associations, mixed $mode, mixed $requestedDate, array $filters = []): array
    {
        $view = $mode === 'week' ? 'week' : 'month';
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $date = $this->anchor($requestedDate, $today);
        $week = $view === 'week';
        $start = ($week ? $date : $date->startOfMonth())->startOfWeek(WeekDay::Monday);
        $end = ($week ? $date : $date->endOfMonth())->endOfWeek(WeekDay::Sunday);
        $days = iterator_to_array($start->daysUntil($end), false);
        $bounds = [$start->toDateString(), $end->toDateString()];
        $type = $filters['type'] ?? 'all';
        $project = $filters['project'] ?? null;
        $deliveries = $this->deliveryEvents($associations)->whereBetween('activity.received_on', $bounds)
            ->where('activity.quantity', '>', 0);
        $trainings = $this->trainingEvents($associations)->where(function (Builder $query) use ($bounds): void {
            $query->whereBetween('activity.held_on', $bounds);
            if (ProjectSchema::trainingSchedulingAvailable()) {
                $query->orWhereBetween('activity.scheduled_on', $bounds);
            }
        });
        if ($project !== null) {
            $deliveries->where('projects.id', $project);
            $trainings->where('projects.id', $project);
        }
        $activities = match ($type) {
            'trainings' => $trainings,
            'deliveries' => $deliveries,
            default => $deliveries->unionAll($trainings),
        };
        if ($type === 'all' && $project === null && $actor->staff_role === null && ProjectSchema::meetingsAvailable()) {
            $activities->unionAll($this->meetings($associations, $start, $end));
        }
        $events = DB::query()->fromSub($activities, 'schedule')->orderBy('activity_date')->orderBy('scheduled_time')->orderBy('title')->orderBy('id')
            ->get()->each(fn (object $event) => $this->present($event, $actor, $today))->groupBy('day');

        return [
            'view' => $view, 'date' => $date, 'today' => $today, 'days' => $days, 'events' => $events,
            'heading' => $week ? $start->format('M j, Y').' – '.$end->format('M j, Y') : $date->format('F Y'),
            'previous' => $week ? $date->subWeek() : $date->subMonthNoOverflow(),
            'next' => $week ? $date->addWeek() : $date->addMonthNoOverflow(),
        ];
    }

    public function timeline(EloquentBuilder $associations, EloquentBuilder $productionAssociations, array $filters): LengthAwarePaginator
    {
        $deliveries = $this->deliveryEvents($associations);
        $trainings = $this->trainingEvents($associations);
        $cycles = $this->projectEvents($productionAssociations, 'project_production_cycles')
            ->where('activity.status', '<>', ProductionCycleStatus::Voided->value)
            ->selectRaw("'cycle' as kind, cast(activity.started_on as text) as activity_date, 'Cycle started' as title,
                'completed' as status, cast(null as text) as quantity, cast(null as text) as unit, cast(null as text) as scheduled_time, cast(null as text) as venue, cast(null as text) as description");
        $harvests = $this->projectEvents($productionAssociations, 'project_harvests')
            ->whereIn('activity.id', ProjectHarvest::query()->effective()->select('id'))
            ->selectRaw("'harvest' as kind, cast(activity.harvest_date as text) as activity_date, 'Harvest recorded' as title,
                'completed' as status, cast(activity.quantity as text) as quantity, concat_ws(' ', 'kg', activity.weight_basis) as unit, cast(null as text) as scheduled_time, cast(null as text) as venue, cast(null as text) as description");

        $events = DB::query()->fromSub($deliveries->unionAll($trainings)->unionAll($cycles)->unionAll($harvests), 'timeline');
        if (isset($filters['q'])) {
            $term = '%'.addcslashes($filters['q'], '\\\\%_').'%';
            $events->where(fn (Builder $query) => $query->whereLike('project_name', $term)
                ->orWhereLike('title', $term)
                ->orWhereRaw("replace(lower(title), 'seaweed seedlings', 'seaweed propagules') like lower(?)", [$term]));
        }
        if (isset($filters['project'])) {
            $events->where('project_id', $filters['project']);
        }
        if (isset($filters['type'])) {
            $events->where('kind', $filters['type']);
        }
        if (isset($filters['from'])) {
            $events->where('activity_date', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $events->where('activity_date', '<=', $filters['to']);
        }

        return $events->orderByDesc('activity_date')->orderBy('kind')->orderByDesc('id')
            ->paginate(25)->appends($filters)
            ->through(function (object $event): object {
                if ($event->kind === 'deliveries') {
                    $event->title = StockingMaterial::deliveryLabel($event->title);
                }

                return $event;
            });
    }

    private function anchor(mixed $requested, CarbonImmutable $today): CarbonImmutable
    {
        if (! is_string($requested) || ! preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $requested, $parts)) {
            return $today;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            ? CarbonImmutable::parse($requested, self::TIMEZONE)
            : $today;
    }

    public function deliveryEvents(EloquentBuilder $associations): Builder
    {
        return $this->scopedEvents($associations, DB::query()->fromSub(ProjectInputs::receiptEvents(), 'activity'))
            ->selectRaw("'deliveries' as kind, cast(activity.received_on as text) as activity_date, activity.item as title,
                'completed' as status, cast(activity.quantity as text) as quantity, cast(activity.unit as text) as unit, cast(null as text) as scheduled_time, cast(null as text) as venue, cast(null as text) as description");
    }

    public function trainingEvents(EloquentBuilder $associations): Builder
    {
        $date = ProjectTrainingRecords::dateExpression();
        $status = ProjectTrainingRecords::statusExpression();
        $time = ProjectSchema::trainingSchedulingAvailable() ? 'activity.scheduled_time' : 'null';
        $venue = ProjectSchema::trainingSchedulingAvailable() ? 'activity.venue' : 'cast(null as text)';
        $description = ProjectSchema::trainingSchedulingAvailable() ? 'activity.description' : 'cast(null as text)';

        return $this->projectEvents($associations, 'project_trainings')
            ->selectRaw("'trainings' as kind, cast($date as text) as activity_date, activity.title,
                $status as status, cast(null as text) as quantity, cast(null as text) as unit, cast($time as text) as scheduled_time, $venue as venue, $description as description");
    }

    private function projectEvents(EloquentBuilder $associations, string $table): Builder
    {
        return $this->scopedEvents($associations, DB::table($table.' as activity'));
    }

    private function scopedEvents(EloquentBuilder $associations, Builder $query): Builder
    {
        return $query->join('projects', 'projects.id', '=', 'activity.project_id')
            ->join('associations', 'associations.id', '=', 'projects.association_id')
            ->whereIn('projects.association_id', clone $associations)->whereNull('projects.archived_at')
            ->select('activity.id', 'activity.project_id', 'projects.association_id', 'projects.project_name', 'associations.name as association_name');
    }

    private function meetings(EloquentBuilder $associations, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return DB::table('association_meetings as activity')->join('associations', 'associations.id', '=', 'activity.association_id')
            ->whereIn('activity.association_id', clone $associations)
            ->where('activity.starts_at', '>=', AssociationMeetings::databaseInstant($start))
            ->where('activity.starts_at', '<', AssociationMeetings::databaseInstant($end->addDay()->startOfDay()))
            ->selectRaw("activity.id, cast(null as uuid) as project_id, activity.association_id, cast(null as text) as project_name,
                associations.name as association_name, 'meetings' as kind, cast(activity.starts_at as text) as activity_date,
                activity.title, activity.status, cast(null as text) as quantity, cast(null as text) as unit, cast(null as text) as scheduled_time, activity.location as venue, cast(null as text) as description");
    }

    private function present(object $event, User $actor, CarbonImmutable $today): void
    {
        $meeting = $event->kind === 'meetings';
        $date = CarbonImmutable::parse($event->activity_date, $meeting ? 'UTC' : self::TIMEZONE)->tz(self::TIMEZONE);
        $event->day = $date->toDateString();
        $event->time = $meeting ? $date->format('g:i A') : null;
        $event->type = match ($event->kind) {
            'deliveries' => 'Delivery',
            'trainings' => 'Training',
            'meetings' => 'Meeting',
        };
        if ($event->kind === 'deliveries') {
            $event->title = StockingMaterial::deliveryLabel($event->title);
        }
        $event->state = match ($event->kind === 'deliveries' ? 'received' : $event->status) {
            'received' => 'Received',
            'completed', 'finalized' => 'Completed',
            'cancelled' => 'Cancelled',
            default => $date->lt($today) ? 'Awaiting completion' : 'Scheduled',
        };
        if ($meeting) {
            $event->state = AssociationMeetings::statusLabel($event->status, $event->activity_date);
        }
        if ($event->kind === 'trainings') {
            $workspace = match ($actor->staff_role) {
                'system_admin' => 'admin',
                'field_officer' => 'field-officer',
                default => 'member',
            };
            $event->state = ProjectTrainingRecords::label($event->status, $event->day);
            $event->time = $event->scheduled_time === null ? null : CarbonImmutable::parse($event->day.' '.$event->scheduled_time, self::TIMEZONE)->format('g:i A');
            $event->url = route("$workspace.workspace.schedules", ['training' => $event->id, 'date' => $event->day, 'type' => 'trainings']);

            return;
        }
        $event->url = match ($actor->staff_role) {
            'system_admin' => route('admin.projects.show', ['project' => $event->project_id, 'records' => $event->kind, 'activity' => $event->id]).'#activity-records',
            'field_officer' => route('field-officer.projects.schedule', ['project' => $event->project_id, 'type' => $event->kind, 'activity' => $event->id]),
            default => $meeting
                ? route('member.meeting-record', [$event->association_id, $event->id])
                : route('member.project-activity', [$event->project_id, $event->kind, $event->id]),
        };
    }
}
