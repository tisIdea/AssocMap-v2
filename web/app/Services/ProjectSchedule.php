<?php

namespace App\Services;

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
            $retry = $this->repeatDelivery($project, $rows, $change);
            if ($retry !== null) {
                return $retry;
            }

            $this->access->requireOpenProject($project);
            $this->requirePlannedCompletion($previous, $change);
            $this->preserveInputPlan($project, $previous, $change);
            $this->preserveCompletion($previous, $change);
            $this->validateDeliverySite($project, $previous, $change);
            $id = $this->persist($project, $recorder, $previous, $change);
            if ($change->type === ProjectActivityType::Delivery && $change->status() === 'completed') {
                $receipt = $rows->where('id', $id)->firstOrFail();
                $this->cycles->linkDelivery($project, $receipt, $change->data['cycle_selection'] ?? null);
                if ($receipt->stock_type !== null && $receipt->site_id !== null) {
                    $project->recordImplementationStart($receipt->delivered_on, stocking: true);
                }
            }

            return $id;
        }, 3);
    }

    private function requirePlannedCompletion(?stdClass $previous, ProjectScheduleChange $change): void
    {
        $isNewDelivery = $previous === null && $change->type === ProjectActivityType::Delivery;
        if ($isNewDelivery && $change->status() === 'completed') {
            throw ValidationException::withMessages(['status' => 'Schedule the input, then confirm the Secretary’s receipt from Project Inputs.']);
        }
    }

    public function changeDeferral(User $actor, Project $project, string $id, array $data): void
    {
        DB::transaction(function () use ($actor, $project, $id, $data): void {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $project = $this->access->lockProject($project, exclusive: true);
            $this->access->requireStaffScope($officer, $project->association_id);
            $this->access->requireOpenProject($project);
            $row = $this->rows($project, ProjectActivityType::Delivery)->whereNull('planned_delivery_id')->where('id', $id);
            $input = (clone $row)->firstOrFail();
            if (! $this->canChangeDeferral($input, $data)) {
                throw ValidationException::withMessages(['action' => 'Only scheduled inputs can be deferred and only deferred inputs can be resumed.']);
            }
            if ($data['action'] === 'defer') {
                $row->update(['deferred_reason' => $data['deferred_reason']]);

                return;
            }

            $site = $this->siteForResumption($project, $input, $data);
            $row->update(['deferred_reason' => null, 'scheduled_on' => $data['scheduled_on'], 'site_id' => $site]);
        }, 3);
    }

    private function canChangeDeferral(stdClass $input, array $data): bool
    {
        if ($input->status !== 'scheduled') {
            return false;
        }

        return $data['action'] !== 'resume' || $input->deferred_reason !== null;
    }

    private function siteForResumption(Project $project, stdClass $input, array $data): int|string|null
    {
        if ($input->stock_type === null) {
            return null;
        }

        $site = $data['site_id'] ?? $input->site_id;
        if ((string) $site !== (string) $input->site_id && $this->hasReceipts($project, $input)) {
            throw ValidationException::withMessages(['site_id' => 'Keep the receiving site once a receipt has been submitted.']);
        }
        ProjectSiteReadiness::requireReady($project, $site);

        return $site;
    }

    private function validateDeliverySite(Project $project, ?stdClass $previous, ProjectScheduleChange $change): void
    {
        if ($change->type !== ProjectActivityType::Delivery) {
            return;
        }
        $values = $change->values($previous);
        $site = $this->deliveryValue('site_id', $values, $previous);
        $stock = $this->deliveryValue('stock_type', $values, $previous);
        if ($stock === null) {
            if ($site !== null) {
                throw ValidationException::withMessages(['site_id' => 'Choose a receiving site only for live inputs.']);
            }

            return;
        }
        if ($change->status() !== 'cancelled') {
            ProjectSiteReadiness::requireReady($project, $site);
        }
    }

    private function deliveryValue(string $field, array $values, ?stdClass $previous): mixed
    {
        return array_key_exists($field, $values) ? $values[$field] : $previous?->{$field};
    }

    private function preserveInputPlan(Project $project, ?stdClass $previous, ProjectScheduleChange $change): void
    {
        if ($previous === null || $change->type !== ProjectActivityType::Delivery) {
            return;
        }

        abort_if($previous->planned_delivery_id !== null, 404);
        $completesPlanDirectly = $previous->status !== 'completed' && $change->status() === 'completed';
        if ($completesPlanDirectly || $this->hasReceipts($project, $previous)) {
            throw ValidationException::withMessages(['status' => 'Record or update receipts from Project Inputs. The original plan is preserved.']);
        }
        $this->preserveApprovedInput($previous, $change);
    }

    private function preserveApprovedInput(stdClass $previous, ProjectScheduleChange $change): void
    {
        if (! $previous->from_approval) {
            return;
        }

        if (! $this->keepsApprovedInput($previous, $change)) {
            throw ValidationException::withMessages(['quantity' => 'Keep the confirmed approval input details when scheduling.']);
        }
    }

    private function keepsApprovedInput(stdClass $previous, ProjectScheduleChange $change): bool
    {
        $fieldsMatch = $previous->item === $change->data['item'] && $previous->unit === $change->data['unit'];

        return $fieldsMatch && BigDecimal::of($previous->quantity)->isEqualTo($change->data['quantity'])
            && StockingMaterial::formValue($previous->stock_type) === ($change->data['stock_type'] ?? null);
    }

    private function hasReceipts(Project $project, stdClass $plan): bool
    {
        return $this->rowsForReceipts($plan)->exists() || ProjectReceiptSubmissions::forPlan($project, $plan->id)->exists();
    }

    private function rowsForReceipts(stdClass $plan): Builder
    {
        return DB::table('project_deliveries')->where('project_id', $plan->project_id)->where('planned_delivery_id', $plan->id);
    }

    private function repeatDelivery(Project $project, Builder $rows, ProjectScheduleChange $change): ?int
    {
        $receiptKey = $change->data['receipt_key'] ?? null;
        $isNewDelivery = $change->type === ProjectActivityType::Delivery && $change->id === null;
        if (! $isNewDelivery || $receiptKey === null) {
            return null;
        }

        $retry = (clone $rows)->where('receipt_key', $receiptKey)->first();
        if ($retry === null) {
            $this->requireUnusedSubmissionKey($project, $receiptKey);

            return null;
        }
        if (! $change->matchesDeliveryRetry($retry)) {
            throw ValidationException::withMessages(['receipt_key' => 'This receipt key is already used for a different delivery.']);
        }
        $this->cycles->preserveDeliveryCycle($retry, $change->data['cycle_selection'] ?? null);

        return $retry->id;
    }

    private function requireUnusedSubmissionKey(Project $project, mixed $key): void
    {
        if (DB::table('project_receipt_submissions')->where('project_id', $project->id)->where('receipt_key', $key)->exists()) {
            throw ValidationException::withMessages(['receipt_key' => 'This key belongs to an existing receipt submission.']);
        }
    }

    private function preserveCompletion(?stdClass $previous, ProjectScheduleChange $change): void
    {
        if ($previous?->status !== 'completed') {
            return;
        }

        if (! $change->preservesCompletion($previous)) {
            throw ValidationException::withMessages(['status' => 'The recorded completion date and stocking type are preserved.']);
        }
    }

    private function persist(Project $project, User $recorder, ?stdClass $previous, ProjectScheduleChange $change): int
    {
        $values = $change->values($previous);
        if ($previous === null) {
            return DB::table($change->type->value)->insertGetId($values + Arr::only($change->data, ['receipt_key']) + [
                'project_id' => $project->id, 'recorded_by' => $recorder->id,
            ]);
        }

        $this->rows($project, $change->type)->where('id', $previous->id)->update($values);

        return $previous->id;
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
