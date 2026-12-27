<?php

namespace App\Services\Project;

use App\Models\AccountRole;
use App\Models\AssociationPosition;
use App\Models\InventoryAction;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectReceiptStatus;
use App\Models\ProjectStatus;
use App\Models\ProjectStocking;
use App\Models\ProjectStockingStatus;
use App\Models\ReceiptExcessStatus;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Closure;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InputReceipts
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private FallbackContext $fallback, private AuditLogger $audit, private Stocking $stocking) {}

    public function record(User $actor, Project $project, ProjectInput $input, string $receivedOn,
        string|int $quantity, string $unit, string $receiver, ?string $fallbackReason = null, ?string $foUnavailableReason = null, ?string $operationKey = null, ?string $excessExplanation = null): ProjectInputReceipt
    {
        return DB::transaction(function () use ($actor, $project, $input, $receivedOn, $quantity, $unit, $receiver, $fallbackReason, $foUnavailableReason, $operationKey, $excessExplanation): ProjectInputReceipt {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $context = $this->fallback->forRecording($actor, $project, AssociationPosition::Secretary, $receivedOn, $fallbackReason, $foUnavailableReason);
            $this->status->ensure($actor, $project, 'input');
            $input = $this->input($project, $input);
            $this->checkUnit($input, $unit);

            $quantity = $this->quantity($quantity);
            $receiver = $this->text($receiver, 'receiver name', 150);

            return $this->once($project, $actor, 'record', $operationKey, [
                $input->id, $receivedOn, $quantity, mb_strtolower(Str::squish($unit)), $receiver,
                $fallbackReason === null ? null : Str::squish($fallbackReason),
                $foUnavailableReason === null ? null : Str::squish($foUnavailableReason),
                ...($excessExplanation === null ? [] : [Str::squish($excessExplanation)]),
            ], fn () => $this->delivery($actor, $project, $input, $context, $quantity, $receiver, $excessExplanation));
        });
    }

    public function recordAdditional(User $actor, Project $project, string $item, ProjectInputCategory $category, string $unit,
        string $receivedOn, string|int $quantity, string $receiver, ?string $fallbackReason = null, ?string $foUnavailableReason = null, ?string $operationKey = null): ProjectInputReceipt
    {
        return DB::transaction(function () use ($actor, $project, $item, $category, $unit, $receivedOn, $quantity, $receiver, $fallbackReason, $foUnavailableReason, $operationKey): ProjectInputReceipt {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $context = $this->fallback->forRecording($actor, $project, AssociationPosition::Secretary, $receivedOn, $fallbackReason, $foUnavailableReason);
            $this->status->ensure($actor, $project, 'input');

            $item = $this->text($item, 'item', 150);
            $unit = $this->text($unit, 'unit', 50);
            $quantity = $this->quantity($quantity);
            $receiver = $this->text($receiver, 'receiver name', 150);

            return $this->once($project, $actor, 'additional', $operationKey, [
                $item, $category->value, $unit, $receivedOn, $quantity, $receiver,
                $fallbackReason === null ? null : Str::squish($fallbackReason),
                $foUnavailableReason === null ? null : Str::squish($foUnavailableReason),
            ], fn () => $this->saveAdditional($actor, $project, $context, $item, $category, $unit, $quantity, $receiver));
        });
    }

    public function correct(User $actor, Project $project, ProjectInput $input, ProjectInputReceipt $receipt,
        string $receivedOn, string|int $quantity, string $unit, string $receiver, string $reason, ?string $operationKey = null): ProjectInputReceipt
    {
        return DB::transaction(function () use ($actor, $project, $input, $receipt, $receivedOn, $quantity, $unit, $receiver, $reason, $operationKey): ProjectInputReceipt {
            $actor = $this->actor($actor);
            $project = $this->project($project);
            $this->authorize($actor, 'correctEntry', $project);
            $this->status->ensure($actor, $project, 'inventory_change');
            $input = $this->input($project, $input);
            $receipt = ProjectInputReceipt::query()->where('input_id', $input->id)->lockForUpdate()->find($this->recordId($receipt));
            if ($receipt === null) {
                throw new DomainRuleException('This receipt is unavailable.');
            }
            $receivedOn = $this->date($receivedOn);
            $this->checkUnit($input, $unit);
            $quantity = $this->quantity($quantity, allowZero: true);
            $receiver = $this->text($receiver, 'receiver name', 150);
            $reason = $this->text($reason, 'correction reason');

            return $this->once($project, $actor, 'correct', $operationKey, [
                $input->id, $receipt->id, $receivedOn, $quantity, mb_strtolower(Str::squish($unit)), $receiver, $reason,
            ], function () use ($actor, $project, $input, $receipt, $receivedOn, $quantity, $receiver, $reason): ProjectInputReceipt {
                if ($receipt->replacement()->exists()) {
                    throw new DomainRuleException('This receipt has already been corrected.');
                }
                if ($receipt->excess_status !== null) {
                    throw new DomainRuleException('Use the excess review workflow for a split delivery.');
                }
                $this->requireUnused($input, $receipt, $receivedOn);

                return $this->delivery($actor, $project, $input, [
                    'recorded_by' => $actor->id, 'event_on' => $receivedOn,
                    'replaces_receipt_id' => $receipt->id, 'correction_reason' => $reason,
                ], $quantity, $receiver, null, $receipt);
            });
        });
    }

    private function delivery(User $actor, Project $project, ProjectInput $input, array $context,
        string $quantity, string $receiver, ?string $explanation, ?ProjectInputReceipt $original = null): ProjectInputReceipt
    {
        if ($input->funding_source === ProjectFundingSource::Saad) {
            $received = ProjectInputReceipt::query()->where('input_id', $input->id)->effective()
                ->when($original, fn ($query) => $query->whereKeyNot($original->id))->sum('quantity');
            $remaining = BigDecimal::max('0.000', BigDecimal::of($input->approved_quantity)->minus($received));
            $excess = BigDecimal::of($quantity)->minus($remaining);
            if ($excess->isPositive()) {
                $context['excess_quantity'] = (string) $excess;
                if ($actor->recognizedRole() === AccountRole::FieldOfficer) {
                    if (Str::squish($explanation ?? '') === '') {
                        throw new DomainRuleException('Explain the excess before accepting it directly.', 'excess_explanation');
                    }
                    $context['excess_status'] = ReceiptExcessStatus::Direct;
                    $context['excess_explanation'] = $this->text($explanation ?? '', 'excess explanation');
                } else {
                    $context['excess_status'] = ReceiptExcessStatus::Pending;
                    $quantity = (string) $remaining;
                }
            }
        }

        return $this->saveReceipt($actor, $project, $input, $context, $quantity, $receiver, $original);
    }

    public function revise(User $actor, Project $project, ProjectInput $input, ProjectInputReceipt $receipt,
        InventoryAction $action, array $data): ProjectInputReceipt
    {
        return DB::transaction(function () use ($actor, $project, $input, $receipt, $action, $data) {
            [$actor, $project] = $this->scoped($actor, $project, $action->ability());
            $this->status->ensure($actor, $project, 'inventory_change');
            $input = $this->input($project, $input, includeVoided: true);
            $receipt = ProjectInputReceipt::query()->where('input_id', $input->id)->lockForUpdate()->find($this->recordId($receipt))
                ?? throw new DomainRuleException('This receipt is unavailable.');
            $date = $receipt->received_on->toDateString();
            $context = $action->ability() === 'reviewExcess'
                ? ['recorded_by' => $actor->id, 'event_on' => $date]
                : $this->fallback->forRecording($actor, $project, AssociationPosition::Secretary, $date, $data['fallback_reason'] ?? null);
            $context['replaces_receipt_id'] = $receipt->id;
            $context['correction_reason'] = $action === InventoryAction::Verify
                ? 'Excess verified as submitted.' : $this->text($data['reason'] ?? '', 'reason');
            $quantity = $action->needsQuantity() ? $this->quantity($data['quantity'] ?? null) : null;

            return $this->once($project, $actor, 'correct', $data['operation_key'], [
                $action->value, $input->id, $receipt->id, $quantity, $context['correction_reason'], $context['fallback_reason'] ?? null,
            ], function () use ($actor, $project, $input, $receipt, $action, $quantity, $context) {
                if ($input->voided_at || $receipt->replacement()->exists()) {
                    throw new DomainRuleException('This receipt has changed. Refresh the history before continuing.');
                }
                if ($input->funding_source === ProjectFundingSource::Association) {
                    $accepted = $this->revisePurchase($actor, $input, $receipt, $action, $quantity);
                } else {
                    if ($action->ability() === 'reviewExcess' && $this->deferredReviews($project, [$receipt->id])->isNotEmpty()) {
                        throw new DomainRuleException('Excess first reported during suspension can be reviewed after resumption.');
                    }
                    [$accepted, $excess, $state] = $this->reviseExcess($actor, $receipt, $action, $quantity);
                    $context += ['excess_quantity' => $excess, 'excess_status' => $state];
                }

                return $this->saveReceipt($actor, $project, $input, $context, $accepted, $receipt->receiver_name, $receipt, $action);
            });
        });
    }

    // An existing receipt can first acquire excess through a correction during suspension.
    public function deferredReviews(Project $project, array $ids): Collection
    {
        if ($project->workflow_status !== ProjectStatus::Suspended || ! $ids) {
            return collect();
        }

        return ProjectAuditLog::query()->where('project_id', $project->id)->where('action', 'receipt_corrected')
            ->whereIn('record_id', $ids)->where('new_values->defer_until_resume', $this->suspensionNumber($project))
            ->pluck('record_id');
    }

    private function suspensionNumber(Project $project): int
    {
        return ProjectAuditLog::query()->where('project_id', $project->id)->where('action', 'project_suspend')->count();
    }

    private function reviseExcess(User $actor, ProjectInputReceipt $receipt, InventoryAction $action, ?string $quantity): array
    {
        $pending = $receipt->excess_status === ReceiptExcessStatus::Pending;
        $returned = $receipt->excess_status === ReceiptExcessStatus::Returned;
        $review = $pending && $receipt->recorded_by !== $actor->id;
        $state = match (true) {
            $review && in_array($action, [InventoryAction::Verify, InventoryAction::CorrectVerify], true) => ReceiptExcessStatus::Verified,
            $review && $action === InventoryAction::ReturnExcess => ReceiptExcessStatus::Returned,
            $returned && $action === InventoryAction::Resubmit => ReceiptExcessStatus::Pending,
            ($pending || $returned) && $action === InventoryAction::WithdrawExcess => ReceiptExcessStatus::Withdrawn,
            default => throw new DomainRuleException('This excess cannot be changed in its current state.'),
        };
        $excess = $quantity ?? $receipt->excess_quantity;
        $total = $this->quantity((string) BigDecimal::of($receipt->quantity)->plus($excess));

        return [$state === ReceiptExcessStatus::Verified ? $total : $receipt->quantity, $excess, $state];
    }

    private function revisePurchase(User $actor, ProjectInput $input, ProjectInputReceipt $receipt, InventoryAction $action, ?string $quantity): string
    {
        if (! BigDecimal::of($receipt->quantity)->isPositive()) {
            throw new DomainRuleException('This purchase receipt was withdrawn.');
        }
        if ($action === InventoryAction::CorrectPurchase) {
            $delta = BigDecimal::of($quantity)->minus($receipt->quantity);
            $this->stocking->ensureCoverage($input, $receipt->received_on->toDateString(), $delta);

            return $quantity;
        }
        if ($action !== InventoryAction::WithdrawPurchase || $this->latestStockingDate($input) !== null) {
            throw new DomainRuleException('Only unused purchases can be withdrawn.');
        }
        if (! ProjectInputReceipt::query()->where('input_id', $input->id)->effective()->whereKeyNot($receipt->id)->exists()) {
            $input->voided_by = $actor->id;
            $this->stamp($input, 'voided_at');
            $input->save();
        }

        return '0.000';
    }

    public function inventory(User $actor, Project $project, bool $workspace = false): Paginator
    {
        return DB::transaction(function () use ($actor, $project, $workspace): Paginator {
            [$actor, $project] = $this->scoped($actor, $project, 'viewInputInventory');
            $this->status->ensure($actor, $project, 'history');
            $inputs = ProjectInput::query()->where('project_id', $project->id)
                ->orderBy('recorded_on')->orderBy('id')->simplePaginate(25);
            $balances = $this->balances($inputs->getCollection());

            return $inputs->through(fn (ProjectInput $input) => [
                'id' => $input->id,
                'item' => $input->item,
                'category' => $input->category,
                'unit' => $input->unit,
                'funding_source' => $input->funding_source,
                'program_year' => $input->program_year,
                'approved_quantity' => $input->approved_quantity,
                'voided' => $input->voided_at !== null,
                'balance' => $balances[$input->id],
            ] + ($workspace ? ['remaining_approved' => $this->remainingApproved($input, $balances[$input->id])] : []));
        });
    }

    private function remainingApproved(ProjectInput $input, array $balance): ?string
    {
        if ($input->voided_at !== null || $input->approved_quantity === null) {
            return null;
        }

        $remaining = BigDecimal::of($input->approved_quantity)->minus($balance['received']);

        return (string) BigDecimal::max($remaining, '0.000');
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

            return $this->balances(collect([$input]))[$input->id];
        });
    }

    private function balances(Collection $inputs): Collection
    {
        $ids = $inputs->pluck('id');
        $received = ProjectInputReceipt::query()->whereIn('input_id', $ids)->whereDoesntHave('replacement')
            ->selectRaw("input_id, sum(quantity) as total,
                sum(excess_quantity) filter (where excess_status = 'verified') as verified,
                sum(excess_quantity) filter (where excess_status = 'direct') as direct,
                sum(excess_quantity) filter (where excess_status in ('pending', 'returned')) as held")
            ->groupBy('input_id')->get()->keyBy('input_id');
        $used = ProjectStocking::query()->whereIn('input_id', $ids)->whereNull('voided_at')
            ->selectRaw('input_id, sum(quantity_used) as total')->groupBy('input_id')->pluck('total', 'input_id');

        return $inputs->mapWithKeys(fn (ProjectInput $input) => [
            $input->id => $this->summarize($input, $received[$input->id]->total ?? '0', $used[$input->id] ?? '0') + [
                'verified_excess' => $received[$input->id]->verified ?? '0.000',
                'direct_excess' => $received[$input->id]->direct ?? '0.000',
                'held_excess' => $received[$input->id]->held ?? '0.000',
            ],
        ]);
    }

    private function summarize(ProjectInput $input, string $received, string $used): array
    {
        $received = BigDecimal::of($received)->toScale(3);
        $used = BigDecimal::of($used)->toScale(3);
        $approved = $input->voided_at === null && $input->approved_quantity !== null ? BigDecimal::of($input->approved_quantity) : null;

        return [
            'received' => (string) $received,
            'utilized' => (string) $used,
            'available' => (string) $received->minus($used),
            'receipt_status' => $this->receiptStatus($received, $approved),
            'stocking_status' => $input->category === ProjectInputCategory::StockingMaterial
                ? $this->stockingStatus($received, $used) : null,
            'saad_accomplishment_percent' => $approved === null ? null
                : (string) $received->multipliedBy(100)->dividedBy($approved, 2, RoundingMode::HalfUp),
        ];
    }

    private function once(Project $project, User $actor, string $action, ?string $key, array $values, Closure $write): ProjectInputReceipt
    {
        if ($key === null) {
            return $write();
        }

        // The project lock serializes replays and inserts for this operation scope.
        $scope = ['project_id' => $project->id, 'actor_id' => $actor->id, 'action' => $action, 'operation_key' => $key];
        $fingerprint = hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
        $operations = DB::table('project_receipt_operations');
        $previous = $operations->where($scope)->first();
        if ($previous !== null) {
            if ($previous->request_fingerprint !== $fingerprint) {
                throw new DomainRuleException('This receipt operation key was already used with different values.');
            }

            return ProjectInputReceipt::query()->findOrFail($previous->receipt_id);
        }

        $receipt = $write();
        $operations->insert($scope + [
            'request_fingerprint' => $fingerprint, 'input_id' => $receipt->input_id, 'receipt_id' => $receipt->id,
        ]);

        return $receipt;
    }

    private function saveAdditional(User $actor, Project $project, array $context, string $item,
        ProjectInputCategory $category, string $unit, string $quantity, string $receiver): ProjectInputReceipt
    {
        $input = new ProjectInput;
        $input->forceFill(Arr::except($context, 'event_on') + [
            'project_id' => $project->id,
            'item' => $item,
            'category' => $category,
            'unit' => $unit,
            'funding_source' => ProjectFundingSource::Association,
            'recorded_on' => $context['event_on'],
        ])->save();
        $this->audit->write($actor, $project, 'additional_input_recorded', $input, $context['event_on'], $context['fallback_reason'],
            new: ['category' => $category->value, 'unit' => $input->unit, 'covered_role' => $context['covered_role']],
            capacity: AssociationPosition::Secretary);

        return $this->saveReceipt($actor, $project, $input, $context, $quantity, $receiver);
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
        $earliest = min($receipt->received_on->toDateString(), $receivedOn);
        if ($this->hasCorrectionDependency($earliest, $this->latestStockingDate($input), $this->hasExpenses($input), $receipt->issues()->exists())) {
            throw new DomainRuleException('This receipt may have been used or has a related record and cannot be corrected.');
        }
    }

    public function correctionLocks(ProjectInput $input, Collection $receipts): Collection
    {
        $latestStocking = $this->latestStockingDate($input);
        $hasExpenses = $this->hasExpenses($input);

        return $receipts->mapWithKeys(fn (ProjectInputReceipt $receipt) => [
            $receipt->id => match (true) {
                $receipt->excess_status !== null => 'Split delivery. Only unresolved excess can be reviewed.',
                (bool) $receipt->replacement_exists => 'This receipt has already been corrected.',
                $this->hasCorrectionDependency($receipt->received_on->toDateString(), $latestStocking, $hasExpenses, $receipt->issues_exists) => 'This receipt may have been used or has a related record and cannot be corrected.',
                default => null,
            },
        ]);
    }

    private function latestStockingDate(ProjectInput $input): ?string
    {
        return ProjectStocking::query()->where('input_id', $input->id)->whereNull('voided_at')->max('stocked_on');
    }

    private function hasExpenses(ProjectInput $input): bool
    {
        return ProjectExpense::query()->where('input_id', $input->id)->exists();
    }

    private function hasCorrectionDependency(string $date, ?string $latestStocking, bool $hasExpenses, bool $hasIssues): bool
    {
        // Any receipt dated on or before the latest stocking could have supplied it.
        return $hasExpenses || $hasIssues || ($latestStocking !== null && $latestStocking >= $date);
    }

    private function saveReceipt(User $actor, Project $project, ProjectInput $input, array $context,
        string $quantity, string $receiver, ?ProjectInputReceipt $original = null, ?InventoryAction $action = null): ProjectInputReceipt
    {
        $receipt = new ProjectInputReceipt;
        $receipt->forceFill(Arr::except($context, 'event_on') + [
            'input_id' => $input->id,
            'received_on' => $context['event_on'],
            'quantity' => $quantity,
            'receiver_name' => $this->text($receiver, 'receiver name', 150),
        ])->save();
        $fields = ['input_id', 'received_on', 'quantity', 'recorded_by', 'covered_role', 'replaces_receipt_id',
            'excess_status', 'excess_quantity', 'excess_explanation', 'fallback_reason'];
        $deferred = $project->workflow_status === ProjectStatus::Suspended && $original && ! $action
            && $receipt->excess_status === ReceiptExcessStatus::Pending;
        $this->audit->write($actor, $project, $action?->value ?? ($original === null ? 'receipt_recorded' : 'receipt_corrected'), $receipt,
            $context['event_on'], $context['correction_reason'] ?? $context['fallback_reason'] ?? null,
            $original === null ? null : Arr::only($original->attributesToArray(), $fields),
            Arr::only($receipt->attributesToArray(), $fields)
            + ($deferred ? ['defer_until_resume' => $this->suspensionNumber($project)] : [])
            + ($original === null ? [] : [
                'receiver_changed' => $original->receiver_name !== $receipt->receiver_name,
            ]),
            $original === null || $action?->ability() === 'reviseInventory' ? AssociationPosition::Secretary : $actor->recognizedRole());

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
