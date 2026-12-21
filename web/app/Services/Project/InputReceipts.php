<?php

namespace App\Services\Project;

use App\Models\AssociationPosition;
use App\Models\Project;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectReceiptStatus;
use App\Models\ProjectStocking;
use App\Models\ProjectStockingStatus;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class InputReceipts
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private FallbackContext $fallback, private AuditLogger $audit) {}

    public function record(User $actor, Project $project, ProjectInput $input, string $receivedOn,
        string|int $quantity, string $unit, string $receiver, ?string $fallbackReason = null, ?string $foUnavailableReason = null): ProjectInputReceipt
    {
        return DB::transaction(function () use ($actor, $project, $input, $receivedOn, $quantity, $unit, $receiver, $fallbackReason, $foUnavailableReason): ProjectInputReceipt {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $context = $this->fallback->forRecording($actor, $project, AssociationPosition::Secretary, $receivedOn, $fallbackReason, $foUnavailableReason);
            $this->status->ensure($actor, $project, 'input');
            $input = $this->input($project, $input);
            $this->checkUnit($input, $unit);

            return $this->saveReceipt($actor, $project, $input, $context, $this->quantity($quantity), $receiver);
        });
    }

    public function recordAdditional(User $actor, Project $project, string $item, ProjectInputCategory $category, string $unit,
        string $receivedOn, string|int $quantity, string $receiver, ?string $fallbackReason = null, ?string $foUnavailableReason = null): ProjectInputReceipt
    {
        return DB::transaction(function () use ($actor, $project, $item, $category, $unit, $receivedOn, $quantity, $receiver, $fallbackReason, $foUnavailableReason): ProjectInputReceipt {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $context = $this->fallback->forRecording($actor, $project, AssociationPosition::Secretary, $receivedOn, $fallbackReason, $foUnavailableReason);
            $this->status->ensure($actor, $project, 'input');

            $input = new ProjectInput;
            $input->forceFill(Arr::except($context, 'event_on') + [
                'project_id' => $project->id,
                'item' => $this->text($item, 'item', 150),
                'category' => $category,
                'unit' => $this->text($unit, 'unit', 50),
                'funding_source' => ProjectFundingSource::Association,
                'recorded_on' => $context['event_on'],
            ])->save();
            $this->audit->write($actor, $project, 'additional_input_recorded', $input, $context['event_on'], $context['fallback_reason'],
                new: ['category' => $category->value, 'unit' => $input->unit, 'covered_role' => $context['covered_role']],
                capacity: AssociationPosition::Secretary);

            return $this->saveReceipt($actor, $project, $input, $context, $this->quantity($quantity), $receiver);
        });
    }

    public function correct(User $actor, Project $project, ProjectInput $input, ProjectInputReceipt $receipt,
        string $receivedOn, string|int $quantity, string $unit, string $receiver, string $reason): ProjectInputReceipt
    {
        return DB::transaction(function () use ($actor, $project, $input, $receipt, $receivedOn, $quantity, $unit, $receiver, $reason): ProjectInputReceipt {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $this->authorize($actor, 'correctEntry', $project);
            $this->status->ensure($actor, $project, 'input');
            $input = $this->input($project, $input);
            $receipt = ProjectInputReceipt::query()->where('input_id', $input->id)->lockForUpdate()->find($this->recordId($receipt));
            if ($receipt === null || $receipt->replacement()->exists()) {
                throw new DomainRuleException('This receipt is unavailable or has already been corrected.');
            }
            $receivedOn = $this->date($receivedOn);
            $this->checkUnit($input, $unit);
            $this->requireUnused($input, $receipt, $receivedOn);

            return $this->saveReceipt($actor, $project, $input, [
                'recorded_by' => $actor->id, 'event_on' => $receivedOn,
                'replaces_receipt_id' => $receipt->id, 'correction_reason' => $this->text($reason, 'correction reason'),
            ], $this->quantity($quantity, allowZero: true), $receiver, $receipt);
        });
    }

    public function balance(User $actor, Project $project, ProjectInput $input): array
    {
        return DB::transaction(function () use ($actor, $project, $input): array {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $this->authorize($actor, 'view', $project);
            $this->status->ensure($actor, $project, 'history');
            $input = $this->input($project, $input, includeVoided: true);
            $this->authorize($actor, 'view', $input);

            $received = BigDecimal::of(ProjectInputReceipt::query()->where('input_id', $input->id)
                ->whereDoesntHave('replacement')->sum('quantity'))->toScale(3);
            $used = BigDecimal::of(ProjectStocking::query()->where('input_id', $input->id)->whereNull('voided_at')
                ->sum('quantity_used'))->toScale(3);
            $approved = $input->voided_at === null && $input->approved_quantity !== null ? BigDecimal::of($input->approved_quantity) : null;

            return [
                'received' => (string) $received,
                'utilized' => (string) $used,
                'available' => (string) $received->minus($used),
                'receipt_status' => $this->receiptStatus($received, $approved),
                'stocking_status' => $this->stockingStatus($received, $used),
                'saad_accomplishment_percent' => $approved === null ? null
                    : (string) $received->multipliedBy(100)->dividedBy($approved, 2, RoundingMode::HalfUp),
            ];
        });
    }

    private function input(Project $project, ProjectInput $input, bool $includeVoided = false): ProjectInput
    {
        return ProjectInput::query()->where('project_id', $project->id)
            ->when(! $includeVoided, fn ($query) => $query->whereNull('voided_at'))
            ->lockForUpdate()->find($this->recordId($input)) ?? throw new DomainRuleException('This input is unavailable.');
    }

    private function checkUnit(ProjectInput $input, string $unit): void
    {
        if (mb_strtolower($this->text($unit, 'unit', 50)) !== mb_strtolower($input->unit)) {
            throw new DomainRuleException('Use the same unit of measure as the input.');
        }
    }

    private function requireUnused(ProjectInput $input, ProjectInputReceipt $receipt, string $receivedOn): void
    {
        // Phase 1 allocates against an input balance, so any prior eligible receipt could have supplied the stocking.
        $earliest = min($receipt->received_on->toDateString(), $receivedOn);
        if (ProjectStocking::query()->where('input_id', $input->id)->whereNull('voided_at')->where('stocked_on', '>=', $earliest)->exists()
            || ProjectExpense::query()->where('input_id', $input->id)->exists() || $receipt->issues()->exists()) {
            throw new DomainRuleException('This receipt may have been used or has a related record and cannot be corrected.');
        }
    }

    private function saveReceipt(User $actor, Project $project, ProjectInput $input, array $context,
        string $quantity, string $receiver, ?ProjectInputReceipt $original = null): ProjectInputReceipt
    {
        $receipt = new ProjectInputReceipt;
        $receipt->forceFill(Arr::except($context, 'event_on') + [
            'input_id' => $input->id,
            'received_on' => $context['event_on'],
            'quantity' => $quantity,
            'receiver_name' => $this->text($receiver, 'receiver name', 150),
        ])->save();
        $fields = ['input_id', 'received_on', 'quantity', 'recorded_by', 'covered_role', 'replaces_receipt_id'];
        $this->audit->write($actor, $project, $original === null ? 'receipt_recorded' : 'receipt_corrected', $receipt,
            $context['event_on'], $context['correction_reason'] ?? $context['fallback_reason'] ?? null,
            $original === null ? null : Arr::only($original->attributesToArray(), $fields),
            Arr::only($receipt->attributesToArray(), $fields) + ($original === null ? [] : [
                'receiver_changed' => $original->receiver_name !== $receipt->receiver_name,
            ]),
            $original === null ? AssociationPosition::Secretary : $actor->recognizedRole());

        return $receipt->refresh();
    }

    private function receiptStatus(BigDecimal $received, ?BigDecimal $approved): ProjectReceiptStatus
    {
        if ($received->isZero()) {
            return ProjectReceiptStatus::NotReceived;
        }
        if ($approved === null) {
            return ProjectReceiptStatus::Received;
        }

        return match ($received->compareTo($approved)) {
            -1 => ProjectReceiptStatus::PartiallyReceived,
            0 => ProjectReceiptStatus::FullyReceived,
            1 => ProjectReceiptStatus::ExcessReceived,
        };
    }

    private function stockingStatus(BigDecimal $received, BigDecimal $used): ?ProjectStockingStatus
    {
        return match (true) {
            $received->isZero() => null,
            $used->isZero() => ProjectStockingStatus::Unstocked,
            $used->isLessThan($received) => ProjectStockingStatus::PartiallyStocked,
            default => ProjectStockingStatus::FullyStocked,
        };
    }
}
