<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use App\Support\UuidRecord;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class ProjectInputReceipts
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private ProductionCycles $cycles,
        private ProjectReceiptPhotos $photos,
    ) {}

    public function save(User $user, Project $project, ProjectInputReceiptChange $change): string
    {
        $uploads = $change->data['photos'] ?? [];
        if ($uploads !== []) {
            $this->authorizeUploads($user, $project, $change);
        }

        return $this->photos->withUploads($uploads, fn (array $photos): string => DB::transaction(
            fn (): string => $this->record($user, $project, $change, $photos),
            3,
        ));
    }

    private function authorizeUploads(User $user, Project $project, ProjectInputReceiptChange $change): void
    {
        DB::transaction(function () use ($user, $project, $change): void {
            [, $project] = $this->authorize($user, $project, $change->data['delivered_on'], exclusive: false);
            $this->plan($project, $change->inputId);
        }, 3);
    }

    private function record(User $user, Project $project, ProjectInputReceiptChange $change, array $photos): string
    {
        $data = $change->data;
        [$actor, $project] = $this->authorize($user, $project, $data['delivered_on'], exclusive: true);
        $plan = $this->plan($project, $change->inputId);
        $submission = null;
        if ($change->receiptId === null) {
            $submission = ProjectReceiptSubmissions::forPlan($project, $plan->id)
                ->where('id', $data['submission_id'])->lockForUpdate()->firstOrFail();
            $data['receipt_key'] = $submission->receipt_key;
            if ($submission->confirmed_delivery_id !== null) {
                $receipt = $this->batches($plan)->where('id', $submission->confirmed_delivery_id)->firstOrFail();
                $this->verifyRetry($receipt, $data);

                return $receipt->id;
            }
            $this->requireReceivablePlan($project, $plan);
            $photos = ProjectReceiptSubmissions::photos($submission->id)->orderBy('position')
                ->get(['storage_key', 'mime_type', 'sha256'])->keyBy('sha256')->map(fn (stdClass $photo) => (array) $photo)->all();
        }

        $this->access->requireOpenProject($project);
        $receipt = $this->existingReceipt($plan, $change);
        if ($plan->stock_type !== null && $receipt?->cycle_id === null) {
            StockingMaterial::requireCommodityMatch($project->commodity()->sharedLock()->value('name'), $plan->stock_type);
        }
        $this->preserveSubmittedProof($project, $plan, $receipt, $photos);
        $this->validateReceiptDetails($plan, $receipt, $data);
        $legacyReceipt = $receipt?->id === $plan->id;
        $total = $legacyReceipt ? null : $this->receivedTotal($plan, $receipt, $data['quantity']);

        $receipt = $this->persist($actor, $plan, $receipt, $data);
        $this->cycles->preserveDeliveryCycle($receipt, $data['cycle_selection'] ?? null);
        $this->photos->attach($receipt->id, $photos);
        if ($submission !== null) {
            $this->confirmSubmission($project, $submission, $receipt);
        }
        if ($total !== null) {
            $this->updateProgress($plan, $total);
        }

        return $receipt->id;
    }

    private function preserveSubmittedProof(Project $project, stdClass $plan, ?stdClass $receipt, array $photos): void
    {
        if ($receipt === null || $photos === []) {
            return;
        }

        if (ProjectReceiptSubmissions::forPlan($project, $plan->id)->where('confirmed_delivery_id', $receipt->id)->exists()) {
            throw ValidationException::withMessages(['photos' => 'The Secretary’s submitted proof is preserved.']);
        }
    }

    private function requireReceivablePlan(Project $project, stdClass $plan): void
    {
        if (! ProjectInputs::canReceive($plan)) {
            throw ValidationException::withMessages(['submission_id' => 'Resume the scheduled input before confirming another receipt.']);
        }
        if ($plan->stock_type !== null) {
            ProjectSiteReadiness::requireReady($project, $plan->site_id);
        }
    }

    private function confirmSubmission(Project $project, stdClass $submission, stdClass $receipt): void
    {
        ProjectReceiptSubmissions::forPlan($project, $submission->planned_delivery_id)->where('id', $submission->id)
            ->update(['confirmed_delivery_id' => $receipt->id]);
    }

    /** @return array{User, Project} */
    private function authorize(User $actor, Project $project, string $date, bool $exclusive): array
    {
        $actor = $this->access->lockActor($actor, 'field_officer');
        $project = $this->access->lockProject($project, exclusive: $exclusive);
        $this->access->requireStaffScope($actor, $project->association_id, $date);

        return [$actor, $project];
    }

    private function plan(Project $project, string $id): stdClass
    {
        $plan = $this->deliveries($project->id)->whereNull('planned_delivery_id')->where('id', $id)->firstOrFail();
        ProjectInputBatches::requireIndividualPlan($plan);

        return $plan;
    }

    private function deliveries(string $projectId): Builder
    {
        return DB::table('project_deliveries')->where('project_id', $projectId);
    }

    private function batches(stdClass $plan): Builder
    {
        return ProjectInputs::confirmed($this->deliveries($plan->project_id))->where('planned_delivery_id', $plan->id);
    }

    private function existingReceipt(stdClass $plan, ProjectInputReceiptChange $change): ?stdClass
    {
        if ($change->receiptId === null) {
            return null;
        }

        if ((string) $plan->id === $change->receiptId && $this->isLegacyReceipt($plan)) {
            return $plan;
        }

        return $this->batches($plan)->where('id', $change->receiptId)->firstOrFail();
    }

    private function verifyRetry(stdClass $receipt, array $data): void
    {
        if ($receipt->delivered_on !== $data['delivered_on'] || ! BigDecimal::of($receipt->quantity)->isEqualTo($data['quantity'])) {
            throw ValidationException::withMessages(['receipt_key' => 'This receipt key is already used for a different receipt.']);
        }
        $this->cycles->preserveDeliveryCycle($receipt, $data['cycle_selection'] ?? null);
    }

    private function validateReceiptDetails(stdClass $plan, ?stdClass $receipt, array $data): void
    {
        if ($receipt !== null && $receipt->delivered_on !== $data['delivered_on']) {
            throw ValidationException::withMessages(['delivered_on' => 'The recorded actual delivery date is preserved.']);
        }
        if ($receipt !== null && BigDecimal::of($data['quantity'])->isLessThan(
            BigDecimal::of(DB::table('project_stockings')->where('delivery_id', $receipt->id)->sum('quantity'))->toScale(2, RoundingMode::HalfUp)
        )) {
            throw ValidationException::withMessages(['quantity' => 'The received quantity cannot be less than the quantity already stocked.']);
        }
        if ($plan->stock_type === null && ($data['cycle_selection'] ?? null) !== null) {
            throw ValidationException::withMessages(['cycle_selection' => 'Choose a cycle only for fingerlings or seaweed propagules.']);
        }
    }

    private function isLegacyReceipt(stdClass $plan): bool
    {
        return ! $plan->is_input_plan && $plan->status === 'completed';
    }

    private function acceptsReceipts(stdClass $plan): bool
    {
        if ($plan->scheduled_on === null || $plan->status === 'cancelled') {
            return false;
        }

        return ! $this->isLegacyReceipt($plan);
    }

    private function receivedTotal(stdClass $plan, ?stdClass $receipt, int|float|string $quantity): BigDecimal
    {
        if (! $this->acceptsReceipts($plan)) {
            throw ValidationException::withMessages(['quantity' => 'This input is unavailable for additional receipts.']);
        }

        $batches = $this->batches($plan);
        if ($receipt !== null) {
            $batches->where('id', '<>', $receipt->id);
        }
        $total = BigDecimal::of($batches->sum('quantity'))->toScale(2, RoundingMode::HalfUp)->plus($quantity);
        if ($total->isGreaterThan($plan->quantity)) {
            throw ValidationException::withMessages(['quantity' => 'The total received cannot exceed the planned quantity.']);
        }

        return $total;
    }

    private function persist(User $actor, stdClass $plan, ?stdClass $receipt, array $data): stdClass
    {
        $deliveries = $this->deliveries($plan->project_id);
        if ($receipt !== null) {
            $deliveries->where('id', $receipt->id)->update(['quantity' => $data['quantity']]);
            $receipt->quantity = $data['quantity'];

            return $receipt;
        }

        $id = UuidRecord::insert($deliveries, [
            'project_id' => $plan->project_id, 'planned_delivery_id' => $plan->id,
            'recorded_by' => $actor->id, 'status' => 'completed', 'is_required' => false,
            'item' => $plan->item, 'unit' => $plan->unit, 'stock_type' => $plan->stock_type, 'location' => $plan->location,
            'delivered_on' => $data['delivered_on'], 'quantity' => $data['quantity'], 'receipt_key' => $data['receipt_key'], 'site_id' => $plan->site_id,
        ]);

        return $deliveries->where('id', $id)->firstOrFail();
    }

    private function updateProgress(stdClass $plan, BigDecimal $total): void
    {
        $completed = $total->isEqualTo($plan->quantity);
        $this->deliveries($plan->project_id)->where('id', $plan->id)->update([
            'is_input_plan' => true, 'status' => $completed ? 'completed' : 'scheduled',
            'delivered_on' => $completed ? $this->batches($plan)->max('delivered_on') : null,
            'deferred_reason' => $completed ? null : $plan->deferred_reason,
        ]);
    }
}
