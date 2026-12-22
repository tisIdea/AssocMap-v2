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

    public function schedule(User $actor, EloquentBuilder $associations, mixed $mode, mixed $requestedDate): array
    {
        $view = $mode === 'week' ? 'week' : 'month';
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $date = $this->anchor($requestedDate, $today);
        $week = $view === 'week';
        $start = ($week ? $date : $date->startOfMonth())->startOfWeek(WeekDay::Monday);
        $end = ($week ? $date : $date->endOfMonth())->endOfWeek(WeekDay::Sunday);
        $days = iterator_to_array($start->daysUntil($end), false);
        $bounds = [$start->toDateString(), $end->toDateString()];
        $deliveries = $this->deliveryEvents($associations)->whereBetween('activity.received_on', $bounds);
        $trainings = $this->trainingEvents($associations)->whereBetween('activity.held_on', $bounds);
        $deliveries->unionAll($trainings);
        if ($actor->staff_role === null && ProjectSchema::meetingsAvailable()) {
            $deliveries->unionAll($this->meetings($associations, $start, $end));
        }
        $events = DB::query()->fromSub($deliveries, 'schedule')->orderBy('activity_date')->orderBy('title')->orderBy('id')
            ->get()->each(fn (object $event) => $this->present($event, $actor, $today))->groupBy('day');

        return [
            'view' => $view, 'date' => $date, 'today' => $today, 'days' => $days, 'events' => $events,
            'heading' => $week ? $start->format('M j, Y').' – '.$end->format('M j, Y') : $date->format('F Y'),
            'previous' => $week ? $date->subWeek() : $date->subMonthNoOverflow(),
            'next' => $week ? $date->addWeek() : $date->addMonthNoOverflow(),
        ];
    }

    public function timeline(EloquentBuilder $associations, EloquentBuilder $productionAssociations): LengthAwarePaginator
    {
        $deliveries = $this->deliveryEvents($associations);
        $trainings = $this->trainingEvents($associations);
        $cycles = $this->projectEvents($productionAssociations, 'project_production_cycles')
            ->where('activity.status', '<>', ProductionCycleStatus::Voided->value)
            ->selectRaw("'cycle' as kind, cast(activity.started_on as text) as activity_date, 'Cycle started' as title,
                'completed' as status, cast(null as text) as quantity, cast(null as text) as unit");
        $harvests = $this->projectEvents($productionAssociations, 'project_harvests')
            ->whereIn('activity.id', ProjectHarvest::query()->effective()->select('id'))
            ->selectRaw("'harvest' as kind, cast(activity.harvest_date as text) as activity_date, 'Harvest recorded' as title,
                'completed' as status, cast(activity.quantity as text) as quantity, concat_ws(' ', 'kg', activity.weight_basis) as unit");

        return DB::query()->fromSub($deliveries->unionAll($trainings)->unionAll($cycles)->unionAll($harvests), 'timeline')
            ->orderByDesc('activity_date')->orderBy('kind')->orderByDesc('id')->paginate(25)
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
                'completed' as status, cast(activity.quantity as text) as quantity, cast(activity.unit as text) as unit");
    }

    private function trainingEvents(EloquentBuilder $associations): Builder
    {
        return $this->projectEvents($associations, 'project_trainings')
            ->selectRaw("'trainings' as kind, cast(activity.held_on as text) as activity_date, activity.title,
                'completed' as status, cast(null as text) as quantity, cast(null as text) as unit");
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
            ->where('activity.starts_at', '>=', $start->utc()->toDateTimeString())
            ->where('activity.starts_at', '<', $end->addDay()->startOfDay()->utc()->toDateTimeString())
            ->selectRaw("activity.id, cast(null as uuid) as project_id, activity.association_id, cast(null as text) as project_name,
                associations.name as association_name, 'meetings' as kind, cast(activity.starts_at as text) as activity_date,
                activity.title, activity.status, cast(null as text) as quantity, cast(null as text) as unit");
    }

    private function present(object $event, User $actor, CarbonImmutable $today): void
    {
        $meeting = $event->kind === 'meetings';
        $date = CarbonImmutable::parse($event->activity_date, $meeting ? 'UTC' : self::TIMEZONE)->tz(self::TIMEZONE);
        $event->day = $date->toDateString();
        $event->time = $meeting ? $date->format('g:i A') : null;
        $event->type = match ($event->kind) {
            'deliveries' => 'Project input',
            'trainings' => 'Training',
            'meetings' => 'Meeting',
        };
        if ($event->kind === 'deliveries') {
            $event->title = StockingMaterial::deliveryLabel($event->title);
        }
        $event->state = match ($event->status) {
            'completed', 'finalized' => 'Completed',
            'cancelled' => 'Cancelled',
            default => $date->lt($today) ? 'Awaiting completion' : 'Scheduled',
        };
        $event->url = match ($actor->staff_role) {
            'system_admin' => route('admin.projects.show', ['project' => $event->project_id, 'records' => $event->kind, 'activity' => $event->id]).'#activity-records',
            'field_officer' => route('field-officer.projects.schedule', ['project' => $event->project_id, 'type' => $event->kind, 'activity' => $event->id]),
            default => $meeting
                ? route('member.meeting-record', [$event->association_id, $event->id])
                : route('member.project-activity', [$event->project_id, $event->kind, $event->id]),
        };
    }
}
