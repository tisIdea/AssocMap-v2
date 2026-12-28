<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\Project;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProjectSchedule
{
    public function __construct(private AssociationWorkflowAccess $access, private ProductionCycles $cycles) {}

    public function save(User $actor, Project $project, ProjectScheduleChange $change): int
    {
        return DB::transaction(function () use ($actor, $project, $change): int {
            $recorder = $this->access->lockActor($actor, 'field_officer');
            $project = $this->access->lockProject($project, exclusive: true);
            $this->access->requireStaffScope($recorder, $project->association_id, $change->completionDate());

            $rows = $this->rows($project, $change->type);
            $previous = $change->id === null ? null : (clone $rows)->where('id', $change->id)->firstOrFail();
            $retry = $this->repeatDelivery($rows, $change);
            if ($retry !== null) {
                return $retry;
            }

            $this->access->requireOpenProject($project);
            $this->preserveCompletion($previous, $change);
            $id = $this->persist($project, $recorder, $previous, $change);
            $current = $rows->where('id', $id)->firstOrFail();
            if ($change->type === ProjectActivityType::Delivery && $change->status() === 'completed') {
                $this->cycles->startForDelivery($project, $current, $recorder);
            }
            // Receipt replays return above; identical updates also avoid a second success event.
            if ($previous === null || Arr::except((array) $previous, ['updated_at']) !== Arr::except((array) $current, ['updated_at'])) {
                $delivery = $change->type === ProjectActivityType::Delivery;
                $fields = $delivery ? ['status', 'quantity'] : ['status'];
                app(AuditRecorder::class)->record($delivery ? 'operation.delivery_saved' : 'operation.training_saved', 'success', $delivery ? 'project_delivery' : 'project_training', (string) $id,
                    $previous === null ? [] : Arr::only((array) $previous, $fields), Arr::only((array) $current, $fields), $recorder);
            }

            return $id;
        }, 3);
    }

    private function repeatDelivery(Builder $rows, ProjectScheduleChange $change): ?int
    {
        if ($change->type !== ProjectActivityType::Delivery || $change->id !== null) {
            return null;
        }
        $receiptKey = $change->data['receipt_key'] ?? null;
        if ($receiptKey === null) {
            return null;
        }

        $retry = (clone $rows)->where('receipt_key', $receiptKey)->first();
        if ($retry === null) {
            return null;
        }
        if (! $this->matchesReceipt($retry, $change->status(), $change->data)) {
            throw ValidationException::withMessages(['receipt_key' => 'This receipt key is already used for a different delivery.']);
        }

        return $retry->id;
    }

    private function preserveCompletion(?stdClass $previous, ProjectScheduleChange $change): void
    {
        if ($previous?->status !== 'completed') {
            return;
        }

        $completionDate = $change->type->completionDateColumn();
        $keepsCompletion = $change->status() === $previous->status
            && $previous->{$completionDate} === $change->completionDate();
        if (! $keepsCompletion || ! $this->keepsStockingType($previous, $change)) {
            throw ValidationException::withMessages(['status' => 'The recorded completion date and stocking type are preserved.']);
        }
    }

    private function keepsStockingType(stdClass $previous, ProjectScheduleChange $change): bool
    {
        if ($change->type !== ProjectActivityType::Delivery || $previous->stock_type === null) {
            return true;
        }

        return ! array_key_exists('stock_type', $change->data) || $previous->stock_type === $change->data['stock_type'];
    }

    private function persist(Project $project, User $recorder, ?stdClass $previous, ProjectScheduleChange $change): int
    {
        $data = $change->data;
        $values = Arr::except($data, ['receipt_key']) + ['is_required' => $previous?->is_required ?? true];
        $values['status'] = $change->status();
        $values[$change->type->completionDateColumn()] = $change->completionDate();
        if ($previous === null) {
            return DB::table($change->type->value)->insertGetId($values + Arr::only($data, ['receipt_key']) + [
                'project_id' => $project->id, 'recorded_by' => $recorder->id,
            ]);
        }

        $this->rows($project, $change->type)->where('id', $previous->id)->update($values);

        return $previous->id;
    }

    private function matchesReceipt(stdClass $receipt, string $status, array $data): bool
    {
        $fields = ['item', 'unit', 'delivered_on', 'stock_type', 'scheduled_on', 'location'];

        return $receipt->status === $status
            && (bool) $receipt->is_required === (bool) ($data['is_required'] ?? true)
            && BigDecimal::of($receipt->quantity)->isEqualTo($data['quantity'])
            && array_all($fields, fn ($field) => $receipt->{$field} === ($data[$field] ?? null));
    }

    public function recordAttendance(User $actor, Project $project, string $trainingId, array $membershipIds): void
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

            $inserted = DB::table('training_attendance')->insertOrIgnore($members->map(fn ($id) => [
                'training_id' => $training->id, 'membership_id' => $id, 'recorded_by' => $recorder->id,
            ])->all());
            if ($inserted > 0) {
                app(AuditRecorder::class)->record('operation.training_attendance_recorded', 'success', 'project_training', (string) $training->id, authenticatedActor: $recorder);
            }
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

    private function rows(Project $project, ProjectActivityType $type): Builder
    {
        return DB::table($type->value)->where('project_id', $project->id);
    }

    public static function hasIncompleteRequirements(Project $project, ProjectActivityType $type): bool
    {
        $required = DB::table($type->value)->where('project_id', $project->id)->where('is_required', true);

        return ! (clone $required)->where('status', 'completed')->exists()
            || $required->where('status', '<>', 'completed')->exists();
    }
}
