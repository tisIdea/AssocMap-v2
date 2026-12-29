<?php

namespace App\Services\Project;

use App\Http\Middleware\DevelopmentPreview;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ProjectTraining;
use App\Models\User;
use App\Services\AssociationWorkflowAccess;
use App\Support\ProjectSchema;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TrainingSchedule
{
    public const ZONE = 'Asia/Manila';

    public const SUSPENDED = 'New training can’t be scheduled while this project is suspended.';

    public function __construct(private AssociationWorkflowAccess $access, private AuditLogger $audit) {}

    public static function writesAvailable(Request $request): bool
    {
        return config('project-workflow.training_writes_enabled') === true
            && ! DevelopmentPreview::enabled($request)
            && DB::getDriverName() === 'pgsql'
            && ProjectSchema::trainingSchedulingAvailable() && ProjectSchema::visitSharingAvailable();
    }

    public function save(User $actor, Project $project, string $action, ?string $id, array $data): string
    {
        return DB::transaction(function () use ($actor, $project, $action, $id, $data): string {
            abort_unless(DB::selectOne('SHOW transaction_isolation')->transaction_isolation === 'read committed', 503);
            $actor = $this->access->lockActor($actor, 'system_admin', 'field_officer');
            $project = $this->access->lockProject($project, exclusive: true);
            $this->access->lockStaffAssignment($actor, $project->association_id);
            abort_unless($actor->can('manageTraining', $project), 404);
            $training = $id === null ? new ProjectTraining : $project->trainings()->lockForUpdate()->findOrFail($id);
            $operation = new ProductionOperation(strtolower($data['operation_key']), $action,
                ['training' => $training->getKey()] + array_diff_key($data, ['operation_key' => true]));
            if ($previous = $operation->previous($project, $actor, $training->getTable())) {
                return $project->trainings()->findOrFail($previous)->id;
            }

            $now = CarbonImmutable::now(self::ZONE);
            $values = array_diff_key($data, ['operation_key' => true]);
            $this->validateMutation($project, $training, $action, $values, $now);
            if ($id === null) {
                $values += [
                    'association_id' => $project->association_id, 'recorded_by' => $actor->id,
                    'status' => 'Scheduled', 'submitted_at' => $now->toIso8601String(),
                ];
            } elseif ($action === 'training_cancelled') {
                $values += ['status' => 'Cancelled', 'cancelled_by' => $actor->id, 'cancelled_at' => $now->toIso8601String()];
            }
            $fields = ['scheduled_on', 'scheduled_time', 'status'];
            $before = $training->exists ? $training->only($fields) : null;
            $project->trainings()->save($training->forceFill($values));
            $this->audit->write($actor, $project, $action, $training, $now->toDateString(),
                old: $before, new: $training->only($fields) + $operation->metadata());

            return $training->id;
        }, 3);
    }

    private function validateMutation(Project $project, ProjectTraining $training, string $action, array $values, CarbonImmutable $now): void
    {
        if ($project->workflow_status === ProjectStatus::Completed) {
            throw ValidationException::withMessages(['project' => 'Training on a completed project is read-only.']);
        }
        if ($action === 'training_scheduled') {
            if ($project->workflow_status === ProjectStatus::Suspended) {
                throw ValidationException::withMessages(['project' => self::SUSPENDED]);
            }
            if ($values['scheduled_on'] < $now->addDays(7)->toDateString()) {
                throw ValidationException::withMessages(['scheduled_on' => 'Schedule training at least seven calendar days ahead in Philippine Time.']);
            }

            return;
        }

        if ($training->status !== 'Scheduled') {
            throw ValidationException::withMessages(['training' => 'This training session is read-only.']);
        }
        if ($action === 'training_cancelled' && $training->scheduled_on <= $now->toDateString()) {
            throw ValidationException::withMessages(['training' => 'Cancellation closes at midnight on the training day.']);
        }
        if ($action === 'training_updated' && self::start($training)->lte($now)) {
            throw ValidationException::withMessages(['training' => 'Editing closes when the training starts.']);
        }
    }

    public static function start(object $training): CarbonImmutable
    {
        return CarbonImmutable::parse($training->scheduled_on.' '.$training->scheduled_time, self::ZONE);
    }
}
