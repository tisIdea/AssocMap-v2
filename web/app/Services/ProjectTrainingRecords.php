<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProjectTrainingRecords
{
    public static function query(string $projectId): Builder
    {
        return DB::table('project_trainings')->where('project_id', $projectId)
            ->select('id', 'project_id', 'held_on', 'title')
            ->selectRaw("cast(null as date) as scheduled_on, cast(null as text) as location, 'completed' as status")
            ->selectSub(DB::table('training_attendance')->selectRaw('count(*)')
                ->whereColumn('training_id', 'project_trainings.id'), 'attendee_count');
    }
}
