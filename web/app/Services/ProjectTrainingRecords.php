<?php

namespace App\Services;

use App\Support\ProjectSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProjectTrainingRecords
{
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
