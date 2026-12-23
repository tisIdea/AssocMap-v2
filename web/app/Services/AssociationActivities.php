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
        if (! ProjectSchema::available()) {
            return new \Illuminate\Pagination\Paginator([], 20);
        }

        $deliveries = DB::query()->fromSub(ProjectInputs::receiptEvents(), 'activity')->join('projects as project', 'project.id', '=', 'activity.project_id')
            ->where('project.association_id', $association)->whereNull('project.archived_at')
            ->selectRaw("activity.id, activity.item as title, 'Delivery' as activity_type,
                cast(activity.received_on as text) as activity_date, cast(null as text) as location, 'completed' as status");
        $date = ProjectTrainingRecords::dateExpression();
        $status = ProjectTrainingRecords::statusExpression();
        $location = ProjectSchema::trainingSchedulingAvailable() ? 'activity.venue' : 'cast(null as text)';
        $trainings = $this->projectActivities('project_trainings', $association)
            ->selectRaw("activity.id, activity.title, 'Training' as activity_type, cast($date as text) as activity_date,
                $location as location, $status as status");
        $visits = $this->projectActivities('project_visits', $association)
            ->selectRaw("activity.id, project.project_name as title, 'Project visit' as activity_type, cast(activity.visit_date as text) as activity_date, cast(null as text) as location, 'completed' as status");
        $activities = $deliveries->unionAll($trainings)->unionAll($visits);
        if (ProjectSchema::meetingsAvailable()) {
            $activities->unionAll(DB::table('association_meetings')->where('association_id', $association)
                ->selectRaw("id, title, 'Meeting' AS activity_type, cast(starts_at as text) as activity_date, location, status"));
        }

        $future = $tab === 'upcoming';
        $today = now('Asia/Manila')->toDateString();
        $rows = DB::query()->fromSub($activities, 'activities')
            ->when($future, fn (Builder $query) => $query->where('status', 'scheduled')
                ->where(fn (Builder $query) => $query->where('activity_type', '<>', 'Training')->orWhere('activity_date', '>=', $today)),
                fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('status', '<>', 'scheduled')
                    ->orWhere(fn (Builder $query) => $query->where('activity_type', 'Training')->where('activity_date', '<', $today))))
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
            $row->status_label = $row->activity_type === 'Training' ? ProjectTrainingRecords::label($row->status, $row->activity_date) : match ($row->status) {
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
