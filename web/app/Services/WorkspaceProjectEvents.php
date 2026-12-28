<?php

namespace App\Services;

use App\Models\ProductionCycleStatus;
use App\Models\ProjectHarvest;
use App\Models\ProjectInstallation;
use App\Models\ProjectUnitInspection;
use App\Models\ProjectVisit;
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

    public function schedule(User $actor, EloquentBuilder $associations, EloquentBuilder $production, array $types, array $filters): array
    {
        $view = $filters['view'] ?? 'month';
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $date = isset($filters['date']) ? CarbonImmutable::parse($filters['date'], self::TIMEZONE) : $today;
        $week = $view === 'week';
        $start = $week ? $date->startOfWeek(WeekDay::Monday) : $date->startOfMonth();
        $end = $week ? $date->endOfWeek(WeekDay::Sunday) : $date->endOfMonth();
        $days = iterator_to_array($start->startOfWeek(WeekDay::Monday)->daysUntil($end->endOfWeek(WeekDay::Sunday)), false);
        $bounds = [$start->toDateString(), $end->toDateString()];
        $type = $filters['type'] ?? 'all';
        $project = $filters['project'] ?? null;
        $sources = [];
        foreach ($type === 'all' ? array_keys($types) : [$type] as $kind) {
            if ($kind === 'meetings') {
                if ($project === null) {
                    $sources[] = $this->meetings($associations, $start, $end)->selectRaw('null::uuid as context_id');
                }

                continue;
            }

            $source = match ($kind) {
                'trainings' => $this->trainingEvents($associations)->whereBetween(DB::raw(ProjectTrainingRecords::dateExpression()), $bounds),
                'deliveries' => $this->deliveryEvents($associations)->whereBetween('activity.received_on', $bounds),
                'visits' => $this->visits($actor, $associations)->whereBetween('activity.visit_date', $bounds),
                'installations' => $this->installations($actor, $associations)->whereBetween('activity.event_on', $bounds),
                'inspections' => $this->inspections($actor, $associations)->whereBetween('activity.inspected_on', $bounds),
                'cycle' => $this->cycles($production)->whereBetween('activity.started_on', $bounds),
                'harvest' => $this->harvests($production)->whereBetween('activity.harvest_date', $bounds),
            };
            if ($project !== null) {
                $source->where('projects.id', $project);
            }
            $sources[] = $source->selectRaw(match ($kind) {
                'installations', 'inspections' => 'activity.site_id as context_id',
                'harvest' => 'activity.cycle_id as context_id',
                default => 'null::uuid as context_id',
            });
        }

        $query = array_shift($sources);
        foreach ($sources as $source) {
            $query->unionAll($source);
        }
        $events = $query ? $query->get()->each(fn (object $event) => $this->present($event, $actor))
            ->sortBy([['day', 'asc'], ['sortTime', 'asc'], ['title', 'asc'], ['id', 'asc']])->groupBy('day') : collect();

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
        $events = DB::query()->fromSub($deliveries->unionAll($trainings)->unionAll($this->cycles($productionAssociations))->unionAll($this->harvests($productionAssociations)), 'timeline');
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

    private function cycles(EloquentBuilder $productionAssociations): Builder
    {
        return $this->projectEvents($productionAssociations, 'project_production_cycles')
            ->where('activity.status', '<>', ProductionCycleStatus::Voided->value)
            ->selectRaw("'cycle' as kind, cast(activity.started_on as text) as activity_date, 'Cycle started' as title,
                'completed' as status, cast(null as text) as quantity, cast(null as text) as unit, cast(null as text) as scheduled_time, cast(null as text) as venue, cast(null as text) as description");
    }

    private function harvests(EloquentBuilder $productionAssociations): Builder
    {
        return $this->projectEvents($productionAssociations, 'project_harvests')
            ->whereIn('activity.id', ProjectHarvest::query()->effective()->select('id'))
            ->selectRaw("'harvest' as kind, cast(activity.harvest_date as text) as activity_date, 'Harvest recorded' as title,
                'completed' as status, cast(activity.quantity as text) as quantity, concat_ws(' ', 'kg', activity.weight_basis) as unit, cast(null as text) as scheduled_time, cast(null as text) as venue, cast(null as text) as description");
    }

    private function visits(User $actor, EloquentBuilder $associations): Builder
    {
        return $this->projectEvents($associations, 'project_visits')
            ->whereIn('activity.id', ProjectVisit::query()->visibleTo($actor)->select('id'))
            ->selectRaw("'visits' as kind, activity.visit_date::text as activity_date, 'Project monitoring visit' as title,
                'completed' as status, null::text as quantity, null::text as unit, null::text as scheduled_time,
                null::text as venue, null::text as description");
    }

    private function installations(User $actor, EloquentBuilder $associations): Builder
    {
        return $this->projectEvents($associations, 'project_installations')
            ->whereIn('activity.id', ProjectInstallation::query()->visibleTo($actor)->select('id'))
            ->join('project_sites as site', 'site.id', '=', 'activity.site_id')
            ->selectRaw("'installations' as kind, activity.event_on::text as activity_date,
                case when activity.completed_on is null then 'Installation started' else 'Installation completed' end as title,
                case when activity.completed_on is null then 'started' else 'completed' end as status,
                null::text as quantity, null::text as unit, null::text as scheduled_time, site.name as venue, null::text as description");
    }

    private function inspections(User $actor, EloquentBuilder $associations): Builder
    {
        $inspections = ProjectUnitInspection::query()->visibleTo($actor)
            ->join('project_units as unit', 'unit.id', '=', 'project_unit_inspections.unit_id')
            ->select('project_unit_inspections.id', 'unit.project_id', 'unit.site_id', 'unit.label',
                'project_unit_inspections.inspected_on', 'project_unit_inspections.status');

        return $this->scopedEvents($associations, DB::query()->fromSub($inspections, 'activity'))
            ->join('project_sites as site', 'site.id', '=', 'activity.site_id')
            ->selectRaw("'inspections' as kind, activity.inspected_on::text as activity_date, concat('Inspection of ', activity.label) as title,
                activity.status, null::text as quantity, null::text as unit, null::text as scheduled_time,
                site.name as venue, null::text as description");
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

    private function present(object $event, User $actor): void
    {
        $meeting = $event->kind === 'meetings';
        $date = CarbonImmutable::parse($event->activity_date, $meeting ? 'UTC' : self::TIMEZONE)->tz(self::TIMEZONE);
        $event->day = $date->toDateString();
        $event->sortTime = $meeting ? $date->toTimeString() : ($event->scheduled_time ?? '24:00:00');
        $event->time = $meeting ? $date->format('g:i A') : null;
        $event->type = match ($event->kind) {
            'deliveries' => 'Delivery',
            'trainings' => 'Training',
            'meetings' => 'Meeting',
            'visits' => 'Monitoring visit',
            'installations' => 'Installation',
            'inspections' => 'Unit inspection',
            'cycle' => 'Production cycle',
            'harvest' => 'Harvest',
        };
        if ($event->kind === 'deliveries') {
            $event->title = StockingMaterial::deliveryLabel($event->title);
        }
        if ($event->scheduled_time !== null) {
            $event->time = CarbonImmutable::parse($event->day.' '.$event->scheduled_time, self::TIMEZONE)->format('g:i A');
        }
        $event->state = match ($event->kind) {
            'meetings' => AssociationMeetings::statusLabel($event->status, $event->activity_date),
            'trainings' => ProjectTrainingRecords::label($event->status, $event->day),
            'deliveries' => 'Received',
            'cycle' => 'Started',
            'harvest' => 'Recorded',
            default => ucfirst($event->status),
        };
        $event->url = $this->destination($event, $actor);
    }

    private function destination(object $event, User $actor): ?string
    {
        if ($event->kind === 'meetings') {
            return $actor->staff_role === null ? route('member.meeting-record', [$event->association_id, $event->id]) : null;
        }
        $workspace = match ($actor->staff_role) {
            'system_admin' => 'admin',
            'field_officer' => 'field-officer',
            default => 'member',
        };
        if ($event->kind === 'trainings') {
            return null; // The view preserves the current calendar filters in the training link.
        }
        if ($event->kind === 'deliveries') {
            return match ($workspace) {
                'admin' => route('admin.projects.show', ['project' => $event->project_id, 'records' => $event->kind, 'activity' => $event->id]).'#activity-records',
                'field-officer' => route('field-officer.projects.schedule', ['project' => $event->project_id, 'type' => $event->kind, 'activity' => $event->id]),
                'member' => route('member.project-activity', [$event->project_id, $event->kind, $event->id]),
            };
        }

        return route("$workspace.projects.show", ['project' => $event->project_id] + match ($event->kind) {
            'visits' => ['tab' => 'visits', 'visit' => $event->id],
            'installations' => ['tab' => 'sites', 'section' => 'installation', 'site' => $event->context_id],
            'inspections' => ['tab' => 'sites', 'section' => 'units', 'site' => $event->context_id],
            'cycle' => ['tab' => 'production', 'cycle' => $event->id],
            'harvest' => ['tab' => 'production', 'cycle' => $event->context_id, 'harvest_view' => 'harvests'],
        });
    }
}
