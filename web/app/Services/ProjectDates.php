<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProjectDates
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function update(User $user, Project $project, array $dates): void
    {
        DB::transaction(function () use ($user, $project, $dates): void {
            $actor = $this->access->lockActor($user, 'system_admin');
            $project = $this->access->lockProject($project, exclusive: true);
            $this->access->requireOpenProject($project);
            if (isset($dates['actual_start_date']) && $project->actual_start_date === null) {
                throw ValidationException::withMessages(['actual_start_date' => 'Record installation or stocking before correcting the actual start.']);
            }
            $start = array_key_exists('start_date', $dates) ? $dates['start_date'] : $project->start_date?->toDateString();
            $end = array_key_exists('expected_end_date', $dates) ? $dates['expected_end_date'] : $project->expected_end_date?->toDateString();
            if ($start !== null && $end !== null && $end < $start) {
                throw ValidationException::withMessages(['expected_end_date' => 'The expected end cannot precede the planned start.']);
            }

            foreach (['start_date', 'actual_start_date'] as $field) {
                if (array_key_exists($field, $dates)) {
                    $reason = $field === 'actual_start_date' ? $dates['reason'] : null;
                    self::audit($project, $actor, $field, $project->{$field}?->toDateString(), $dates[$field], $reason);
                }
            }
            $project->forceFill(collect($dates)->only(['start_date', 'expected_end_date', 'actual_start_date'])->all())->save();
        }, 3);
    }

    public static function audit(Project $project, User $actor, string $field, ?string $previous, ?string $new, ?string $reason = null): void
    {
        if ($previous !== $new) {
            DB::table('project_date_changes')->insert([
                'id' => (string) Str::uuid7(),
                'project_id' => $project->id, 'changed_by' => $actor->id, 'field' => $field,
                'previous_date' => $previous, 'new_date' => $new, 'reason' => $reason,
            ]);
        }
    }
}
