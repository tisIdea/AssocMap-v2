<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProjectTrainingAttendance
{
    public function __construct(private AssociationWorkflowAccess $access) {}

    public function record(User $actor, Project $project, string $trainingId, array $membershipIds): void
    {
        DB::transaction(function () use ($actor, $project, $trainingId, $membershipIds): void {
            $recorder = $this->access->lockActor($actor, 'field_officer', null);
            $project = $this->access->lockProject($project);
            $this->access->requireOpenProject($project);
            $training = DB::table('project_trainings')->where('project_id', $project->id)
                ->where('id', $trainingId)->lockForUpdate()->firstOrFail();
            $this->authorizeAttendance($recorder, $project, $training);
            $members = Membership::query()->where('association_id', $project->association_id)
                ->currentOn($training->held_on)->whereIn('id', $membershipIds)->sharedLock()->pluck('id');

            if ($members->count() !== count($membershipIds)) {
                throw ValidationException::withMessages(['membership_ids' => 'All attendees must belong to this association on the training date.']);
            }

            DB::table('training_attendance')->insertOrIgnore($members->map(fn ($id) => [
                'training_id' => $training->id, 'membership_id' => $id, 'recorded_by' => $recorder->id,
            ])->all());
        }, 3);
    }

    private function authorizeAttendance(User $recorder, Project $project, stdClass $training): void
    {
        if ($recorder->staff_role === null) {
            $this->access->requireOfficer($recorder, $project->association_id, 'secretary');
        } else {
            $this->access->requireStaffScope($recorder, $project->association_id, $training->held_on);
        }

        if ($training->status !== 'completed' || $training->held_on > now('Asia/Manila')->toDateString()) {
            throw ValidationException::withMessages(['training' => 'Attendance is available after the training has been completed.']);
        }
    }
}
