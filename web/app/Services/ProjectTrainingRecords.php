<?php

namespace App\Services;

use App\Support\ProjectSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProjectTrainingRecords
{
    private const PAGE_SIZE = 10;

    public static function query(string $projectId): Builder
    {
        return self::records(DB::table('project_trainings as activity')->where('project_id', $projectId));
    }

    public static function records(Builder $query): Builder
    {
        $query->select('activity.id', 'activity.project_id', 'activity.held_on', 'activity.title')
            ->selectRaw(self::dateExpression().' as activity_date, '.self::statusExpression().' as status');

        return ProjectSchema::trainingSchedulingAvailable()
            ? $query->addSelect('activity.scheduled_on', 'activity.scheduled_time', 'activity.description', 'activity.venue as location')
            : $query->selectRaw('cast(null as date) as scheduled_on, cast(null as text) as scheduled_time, cast(null as text) as description, cast(null as text) as location');
    }

    public static function page(string $projectId, string $today, array $filters, int $page): array
    {
        $labelled = DB::query()->fromSub(self::query($projectId), 'sessions')
            ->select('id', 'title', 'activity_date', 'scheduled_on', 'scheduled_time', 'location')
            ->selectRaw("case
                when status <> 'scheduled' then initcap(status)
                when activity_date < ? then 'Past'
                when activity_date = ? then 'Today'
                else 'Upcoming' end as label", [$today, $today]);
        $query = DB::query()->fromSub($labelled, 'trainings');
        $counts = (clone $query)->selectRaw('label, count(*) as total')->groupBy('label')->pluck('total', 'label');
        $summary = [
            'Upcoming' => $counts->get('Upcoming', 0) + $counts->get('Today', 0),
            'Past' => $counts->get('Past', 0) + $counts->get('Completed', 0),
            'Cancelled' => $counts->get('Cancelled', 0),
        ];
        if (isset($filters['q'])) {
            $query->whereRaw('position(lower(?) in lower(title)) > 0', [$filters['q']]);
        }
        foreach (['status' => ['label', '='], 'from' => ['activity_date', '>='], 'to' => ['activity_date', '<=']] as $key => [$column, $operator]) {
            if (isset($filters[$key])) {
                $query->where($column, $operator, $filters[$key]);
            }
        }
        $total = $filters ? (clone $query)->count() : array_sum($summary);
        $page = min($page, max(1, (int) ceil($total / self::PAGE_SIZE)));
        $rows = $query->orderByRaw("case when label in ('Upcoming', 'Today') then 0 when label = 'Cancelled' then 2 else 1 end")
            ->orderByRaw("case when label in ('Upcoming', 'Today') then activity_date end")
            ->orderByDesc('activity_date')->orderBy('scheduled_time')->orderBy('id')
            ->paginate(self::PAGE_SIZE, page: $page, total: $total)->appends(['tab' => 'trainings'] + $filters);

        return compact('rows', 'summary');
    }

    public static function dateExpression(): string
    {
        return ProjectSchema::trainingSchedulingAvailable() ? 'coalesce(activity.scheduled_on, activity.held_on)' : 'activity.held_on';
    }

    public static function statusExpression(): string
    {
        return ProjectSchema::trainingSchedulingAvailable() ? 'lower(activity.status)' : "'completed'";
    }

    public static function label(string $status, string $date): string
    {
        if ($status !== 'scheduled') {
            return ucfirst($status);
        }

        return match ($date <=> now('Asia/Manila')->toDateString()) {
            -1 => 'Past',
            0 => 'Today',
            1 => 'Upcoming',
        };
    }
}
