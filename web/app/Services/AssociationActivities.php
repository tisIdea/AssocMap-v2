<?php

namespace App\Services;

use App\Support\ProjectSchema;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AssociationActivities
{
    public function feed(string $association, string $tab): Paginator
    {
        // TEMP: remove after the projects migrations are applied
        if (! ProjectSchema::available()) {
            return new \Illuminate\Pagination\Paginator([], 20);
        }

        $meetings = DB::table('association_meetings')->where('association_id', $association)
            ->selectRaw("id, title, 'Meeting' AS activity_type, cast(starts_at as text) as activity_date, location, status");
        $deliveries = $this->projectActivities('project_deliveries', $association)
            ->where(fn (Builder $query) => $query->whereNotNull('activity.scheduled_on')->orWhereNotNull('activity.delivered_on'))
            ->whereNull('activity.deferred_reason')
            ->selectRaw("activity.id, activity.item as title, 'Delivery' as activity_type, cast(coalesce(activity.delivered_on, activity.scheduled_on) as text) as activity_date, activity.location, activity.status");
        if ($tab !== 'upcoming') {
            $deliveries->where(fn (Builder $query) => $query->where('activity.is_input_plan', false)->orWhere('activity.status', 'cancelled'));
        }
        $trainings = $this->projectActivities('project_trainings', $association)
            ->selectRaw("activity.id, activity.title, 'Training' as activity_type, cast(coalesce(activity.held_on, activity.scheduled_on) as text) as activity_date, activity.location, activity.status");
        $visits = $this->projectActivities('project_visits', $association)
            ->selectRaw("activity.id, project.project_name as title, 'Project visit' as activity_type, cast(activity.visit_date as text) as activity_date, cast(null as text) as location, 'completed' as status");

        $future = $tab === 'upcoming';
        // Scheduled activities remain in Upcoming, including those awaiting confirmation.
        $rows = DB::query()->fromSub($meetings->unionAll($deliveries)->unionAll($trainings)->unionAll($visits), 'activities')
            ->where('status', $future ? '=' : '<>', 'scheduled')
            ->orderBy('activity_date', $future ? 'asc' : 'desc')->orderBy('activity_type')->orderBy('id')
            ->simplePaginate(20)->withQueryString();

        return $rows->through(function ($row) {
            $meeting = $row->activity_type === 'Meeting';
            $date = $meeting
                ? CarbonImmutable::parse($row->activity_date, 'UTC')->tz('Asia/Manila')
                : CarbonImmutable::parse($row->activity_date, 'Asia/Manila');
            $now = now('Asia/Manila');
            $past = $meeting ? $date->lt($now) : $date->toDateString() < $now->toDateString();
            $row->display_date = $date->format($meeting ? 'M j, Y, g:i A' : 'M j, Y');
            if ($row->activity_type === 'Delivery') {
                $row->title = StockingMaterial::deliveryLabel($row->title);
            }
            $row->status_label = match ($row->status) {
                'completed', 'finalized' => 'Completed',
                'cancelled' => 'Cancelled',
                default => $past ? 'Awaiting completion' : 'Scheduled',
            };

            return $row;
        });
    }

    private function projectActivities(string $table, string $association): Builder
    {
        return DB::table("$table as activity")->join('projects as project', 'project.id', '=', 'activity.project_id')
            ->where('project.association_id', $association)->whereNull('project.archived_at');
    }
}
