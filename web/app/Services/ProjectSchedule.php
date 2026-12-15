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

    public function changeDeferral(User $actor, Project $project, string $id, array $data): void
    {
        DB::transaction(function () use ($actor, $project, $id, $data): void {
            $officer = $this->access->lockActor($actor, 'field_officer');
            $project = $this->access->lockProject($project, exclusive: true);
            $this->access->requireStaffScope($officer, $project->association_id);
            $this->access->requireOpenProject($project);
            $row = $this->rows($project, ProjectActivityType::Delivery)->whereNull('planned_delivery_id')->where('id', $id);
            $input = (clone $row)->firstOrFail();
            if ($input->status !== 'scheduled' || ($data['action'] === 'resume' && $input->deferred_reason === null)) {
                throw ValidationException::withMessages(['action' => 'Only scheduled inputs can be deferred and only deferred inputs can be resumed.']);
            }
            if ($data['action'] === 'defer') {
                $row->update(['deferred_reason' => $data['deferred_reason']]);

                return;
            }

            $site = $data['site_id'] ?? $input->site_id;
            if ($input->stock_type !== null) {
                if ((string) $site !== (string) $input->site_id
                    && ($this->rowsForReceipts($input)->exists() || ProjectReceiptSubmissions::forPlan($project, $id)->exists())) {
                    throw ValidationException::withMessages(['site_id' => 'Keep the receiving site once a receipt has been submitted.']);
                }
                ProjectSiteReadiness::requireReady($project, $site);
            }
            $row->update(['deferred_reason' => null, 'scheduled_on' => $data['scheduled_on'], 'site_id' => $input->stock_type === null ? null : $site]);
        }, 3);
    }

    private function validateDeliverySite(Project $project, ?stdClass $previous, ProjectScheduleChange $change): void
    {
        if ($change->type !== ProjectActivityType::Delivery) {
            return;
        }
        if ($change->status() === 'completed' && $previous === null) {
            throw ValidationException::withMessages(['status' => 'Schedule the input, then confirm the Secretary’s receipt from Project Inputs.']);
        }
        $values = $change->values($previous);
        $site = array_key_exists('site_id', $values) ? $values['site_id'] : $previous?->site_id;
        $stock = array_key_exists('stock_type', $values) ? $values['stock_type'] : $previous?->stock_type;
        if ($site !== null && $stock === null) {
            throw ValidationException::withMessages(['site_id' => 'Choose a receiving site only for live inputs.']);
        }
        if ($change->status() !== 'cancelled' && $stock !== null) {
            ProjectSiteReadiness::requireReady($project, $site);
        }
    }

    private function preserveInputPlan(Project $project, ?stdClass $previous, ProjectScheduleChange $change): void
    {
        if ($previous === null || $change->type !== ProjectActivityType::Delivery) {
            return;
        }

        abort_if($previous->planned_delivery_id !== null, 404);
        $completesPlanDirectly = $previous->status !== 'completed' && $change->status() === 'completed';
        if ($completesPlanDirectly || $this->rowsForReceipts($previous)->exists()
            || ProjectReceiptSubmissions::forPlan($project, $previous->id)->exists()) {
            throw ValidationException::withMessages(['status' => 'Record or update receipts from Project Inputs. The original plan is preserved.']);
        }
        if ($previous->from_approval && ($previous->item !== $change->data['item'] || $previous->unit !== $change->data['unit']
            || ! BigDecimal::of($previous->quantity)->isEqualTo($change->data['quantity'])
            || StockingMaterial::formValue($previous->stock_type) !== ($change->data['stock_type'] ?? null))) {
            throw ValidationException::withMessages(['quantity' => 'Keep the confirmed approval input details when scheduling.']);
        }
    }

    private function rowsForReceipts(stdClass $plan): Builder
    {
        return DB::table('project_deliveries')->where('project_id', $plan->project_id)->where('planned_delivery_id', $plan->id);
    }

    private function repeatDelivery(Project $project, Builder $rows, ProjectScheduleChange $change): ?int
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
            if (DB::table('project_receipt_submissions')->where('project_id', $project->id)
                ->where('receipt_key', $receiptKey)->exists()) {
                throw ValidationException::withMessages(['receipt_key' => 'This key belongs to an existing receipt submission.']);
            }

            return null;
        }
        if (! $change->matchesDeliveryRetry($retry)) {
            throw ValidationException::withMessages(['receipt_key' => 'This receipt key is already used for a different delivery.']);
        }
        $this->cycles->preserveDeliveryCycle($retry, $change->data['cycle_selection'] ?? null);

        return $retry->id;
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
