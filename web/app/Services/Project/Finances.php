<?php

namespace App\Services\Project;

use App\Models\AccountRole;
use App\Models\AssociationPosition;
use App\Models\FinanceAcceptance;
use App\Models\FinanceEntryType;
use App\Models\FinanceVerificationStatus;
use App\Models\HarvestUsePurpose;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectExpense;
use App\Models\ProjectFinanceChange;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectHarvestUse;
use App\Models\ProjectInput;
use App\Models\ProjectInvestmentPlan;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectStatus;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Finances
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit, private FallbackContext $fallback) {}

    public const RESERVED = [FinanceVerificationStatus::PendingVerification, FinanceVerificationStatus::Verified];

    public const SALE_RESERVATIONS = [...self::RESERVED, FinanceVerificationStatus::Returned];

    public static function verifiedSales(string $projectId): Builder
    {
        return ProjectHarvestSale::query()->where('status', FinanceVerificationStatus::Verified)
            ->whereHas('harvest', fn (Builder $harvest) => $harvest->where('project_id', $projectId)->effective());
    }

    public function sale(
        User $actor,
        Project $project,
        ProjectHarvest $harvest,
        string $date,
        mixed $kg,
        mixed $price,
        ?string $buyer = null,
        ?string $reason = null,
        ?string $foUnavailableReason = null,
        ?UploadedFile $evidence = null,
        ?ProductionOperation $operation = null,
    ): ProjectHarvestSale {
        return $this->allocate($actor, $project, $harvest, $date, $kg, new ProjectHarvestSale, [
            'sale_date' => $date, 'unit_price' => $this->money($price), 'buyer' => $buyer === null ? null : $this->text($buyer, 'buyer', 150),
        ], $reason, $foUnavailableReason, $evidence, $operation);
    }

    public function useHarvest(
        User $actor,
        Project $project,
        ProjectHarvest $harvest,
        string $date,
        mixed $kg,
        HarvestUsePurpose $purpose,
        ?string $reason = null,
        ?string $foUnavailableReason = null,
        ?ProductionOperation $operation = null,
    ): ProjectHarvestUse {
        return $this->allocate($actor, $project, $harvest, $date, $kg, new ProjectHarvestUse, ['used_on' => $date, 'purpose' => $purpose], $reason, $foUnavailableReason, operation: $operation);
    }

    private function allocate(
        User $actor,
        Project $project,
        ProjectHarvest $harvest,
        string $date,
        mixed $kg,
        Model $entry,
        array $fields,
        ?string $reason,
        ?string $foUnavailableReason,
        ?UploadedFile $evidence = null,
        ?ProductionOperation $operation = null,
    ): Model {
        return PrivateEvidence::transaction(function (PrivateEvidence $uploads) use ($actor, $project, $harvest, $date, $kg, $entry, $fields, $reason, $foUnavailableReason, $evidence, $operation) {
            [$actor, $project] = $this->scoped($actor, $project);
            $context = $this->treasurer($actor, $project, $date, $reason, $foUnavailableReason);
            $harvest = $this->harvest($project, $this->recordId($harvest));
            if ($previous = $operation?->previous($project, $actor)) {
                $this->status->ensure($actor, $project, 'history');

                return $entry->newQuery()->where('harvest_id', $harvest->id)->findOrFail($previous);
            }
            $this->status->ensure($actor, $project, 'finance');
            $quantity = $this->quantity($kg);
            $this->reserve($harvest, $date, $quantity);
            if ($evidence) {
                $entry->evidence_key = $uploads->store($evidence, true);
            }
            $column = $entry instanceof ProjectHarvestSale ? 'quantity_sold' : 'quantity_used';
            $entry->forceFill($fields + ['harvest_id' => $harvest->id, $column => $quantity]);

            return $this->submit($actor, $project, $entry, $date, $context, $operation);
        });
    }

    private function harvest(Project $project, string $id): ProjectHarvest
    {
        $cycleId = ProjectHarvest::query()->where('project_id', $project->id)->whereKey($id)->value('cycle_id');
        $cycle = $project->cycles()->lockForUpdate()->find($cycleId);

        return $cycle?->harvests()->whereNull('voided_at')->lockForUpdate()->find($id) ?? throw new DomainRuleException('Harvest unavailable.');
    }

    private function available(ProjectHarvest $harvest, ?Model $exclude = null): BigDecimal
    {
        $sold = ProjectHarvestSale::query()->where('harvest_id', $harvest->id)->whereIn('status', self::SALE_RESERVATIONS)
            ->when($exclude instanceof ProjectHarvestSale, fn ($q) => $q->whereKeyNot($exclude->id))->sum('quantity_sold');
        $used = ProjectHarvestUse::query()->where('harvest_id', $harvest->id)->whereIn('status', self::RESERVED)
            ->when($exclude instanceof ProjectHarvestUse, fn ($q) => $q->whereKeyNot($exclude->id))->sum('quantity_used');

        return BigDecimal::of($harvest->quantity)->minus($sold)->minus($used);
    }

    private function reserve(ProjectHarvest $harvest, string $date, string $quantity, ?Model $exclude = null): void
    {
        if ($date < $harvest->harvest_date->toDateString() || $this->available($harvest, $exclude)->isLessThan($quantity)) {
            throw new DomainRuleException('Check the harvest date and available kilograms.');
        }
    }

    public function expense(
        User $actor,
        Project $project,
        string $date,
        string $category,
        mixed $amount,
        ?ProjectInput $input = null,
        ?ProjectProductionCycle $cycle = null,
        ?string $reason = null,
        ?string $foUnavailableReason = null,
        ?ProductionOperation $operation = null,
    ): ProjectExpense {
        return DB::transaction(function () use ($actor, $project, $date, $category, $amount, $input, $cycle, $reason, $foUnavailableReason, $operation) {
            [$actor, $project] = $this->scoped($actor, $project);
            $context = $this->treasurer($actor, $project, $date, $reason, $foUnavailableReason);
            if ($previous = $operation?->previous($project, $actor)) {
                $this->status->ensure($actor, $project, 'history');

                return $project->expenses()->findOrFail($previous);
            }
            if (! $input && ! $cycle) {
                throw new DomainRuleException('Link an input or cycle.');
            }
            if ($input) {
                $input = ProjectInput::query()
                    ->where('project_id', $project->id)
                    ->whereNull('voided_at')
                    ->where('funding_source', ProjectFundingSource::Association)
                    ->lockForUpdate()->find($this->recordId($input));
                if (! $input || ProjectExpense::query()->where('input_id', $input->id)
                    ->where('status', '<>', FinanceVerificationStatus::Voided)->exists()) {
                    throw new DomainRuleException('Select an unlinked association purchase.');
                }
                $cycle = $this->replacementCycle($project, $input, $cycle);
            }
            $cycle = $cycle ? $this->lockedCycle($project, $cycle) : null;
            $entry = (new ProjectExpense)->forceFill([
                'project_id' => $project->id,
                'input_id' => $input?->id,
                'cycle_id' => $cycle?->id,
                'incurred_on' => $date,
                'category' => $this->text($category, 'category', 100),
                'amount' => $this->money($amount),
            ]);
            $this->status->ensure($actor, $project, 'finance', $entry);

            return $this->submit($actor, $project, $entry, $date, $context, $operation);
        });
    }

    private function replacementCycle(Project $project, ProjectInput $input, ?ProjectProductionCycle $cycle): ?ProjectProductionCycle
    {
        $history = ProjectExpense::query()->where('project_id', $project->id)->where('input_id', $input->id)
            ->where('status', FinanceVerificationStatus::Voided);
        $plan = ProjectInvestmentPlan::query()->where('project_id', $project->id)
            ->whereIn('expense_id', (clone $history)->select('id'))->first();
        $cycleId = $plan ? $plan->cycle_id : $history->orderByDesc('submitted_at')->orderByDesc('id')->value('cycle_id');
        if ($cycle && ($plan || $cycleId) && $cycleId !== $cycle->id) {
            throw new DomainRuleException('Keep the original cycle or investment link for this purchase.');
        }

        return $cycle ?? ($cycleId ? $project->cycles()->findOrFail($cycleId) : null);
    }

    public function invest(
        User $actor,
        Project $project,
        string $date,
        ?string $source = null,
        mixed $amount = null,
        ?ProjectExpense $expense = null,
        ?string $reason = null,
        ?string $foUnavailableReason = null,
        ?ProductionOperation $operation = null,
    ): ProjectInvestmentPlan {
        return DB::transaction(function () use ($actor, $project, $date, $source, $amount, $expense, $reason, $foUnavailableReason, $operation) {
            [$actor, $project] = $this->scoped($actor, $project);
            $context = $this->treasurer($actor, $project, $date, $reason, $foUnavailableReason);
            if ($previous = $operation?->previous($project, $actor)) {
                $this->status->ensure($actor, $project, 'history');

                return $project->investmentPlans()->findOrFail($previous);
            }
            $this->status->ensure($actor, $project, 'stocking');
            if ($expense) {
                $expense = ProjectExpense::query()
                    ->where('project_id', $project->id)
                    ->whereNull('cycle_id')
                    ->whereIn('status', self::RESERVED)
                    ->whereIn('input_id', ProjectInput::query()->where('project_id', $project->id)->whereNull('voided_at')->select('id'))
                    ->where('incurred_on', '<=', $date)
                    ->lockForUpdate()->find($this->recordId($expense));
                if (! $expense
                    || $amount !== null
                    || $source !== null
                    || ProjectInvestmentPlan::query()->whereIn('expense_id', ProjectExpense::query()
                        ->where('project_id', $project->id)->where('input_id', $expense->input_id)->select('id'))->exists()) {
                    throw new DomainRuleException('Link one available purchase without another planned amount.');
                }
            } else {
                $source = $this->text($source, 'investment source', 150);
                $amount = $this->money($amount);
            }
            $plan = new ProjectInvestmentPlan;
            $plan->forceFill($context + [
                'project_id' => $project->id,
                'planned_on' => $date,
                'source' => $source,
                'amount' => $amount,
                'expense_id' => $expense?->id,
            ])->save();
            $this->audit->write($actor, $project,
                'investment_recorded', $plan, $date, $context['fallback_reason'],
                new: $plan->only(['planned_on', 'amount', 'expense_id', 'covered_role']) + ($operation?->metadata() ?? []),
                capacity: AssociationPosition::Treasurer);

            return $plan;
        });
    }

    private function submit(User $actor, Project $project, Model $entry, string $date, array $context, ?ProductionOperation $operation): Model
    {
        $method = match (true) {
            $entry instanceof ProjectHarvestUse => FinanceAcceptance::ImmediateUse,
            $actor->recognizedRole() === AccountRole::FieldOfficer => FinanceAcceptance::FieldOfficerDirect,
            default => null,
        };
        $entry->forceFill($context + [
            'status' => $method ? FinanceVerificationStatus::Verified : FinanceVerificationStatus::PendingVerification,
            'acceptance_method' => $method,
        ])->save();
        $this->audit->write($actor, $project, 'finance_submitted', $entry, $date, $context['fallback_reason'],
            new: $this->snapshot($entry) + ($operation?->metadata() ?? []), capacity: AssociationPosition::Treasurer);

        return $entry;
    }

    private function snapshot(Model $entry): array
    {
        $values = Arr::only($entry->getAttributes(), [
            'project_id', 'input_id', 'cycle_id', 'harvest_id', 'incurred_on', 'category', 'amount',
            'quantity_sold', 'unit_price', 'sale_date', 'quantity_used', 'purpose', 'used_on',
            'status', 'acceptance_method', 'entry_version', 'recorded_by', 'covered_role', 'reviewed_by', 'reviewed_at', 'review_reason',
        ]);
        if ($entry instanceof ProjectHarvestSale) {
            $values['buyer_recorded'] = $entry->buyer !== null;
            if ($entry->buyer !== null || $entry->evidence_key !== null) {
                $values['private_evidence_and_buyer'] = Crypt::encryptString(json_encode([
                    'buyer' => $entry->buyer, 'evidence_key' => $entry->evidence_key,
                ], JSON_THROW_ON_ERROR));
            }
        }

        return $values;
    }

    private function lockedEntry(Project $project, ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry): array
    {
        $id = $this->recordId($entry);
        $harvest = null;
        if ($entry instanceof ProjectExpense) {
            $query = ProjectExpense::query()->where('project_id', $project->id);
        } else {
            $query = $entry::query()->whereHas('harvest', fn ($q) => $q->where('project_id', $project->id));
            $harvestId = (clone $query)->whereKey($id)->value('harvest_id') ?? throw new DomainRuleException('Entry unavailable.');
            $harvest = $this->harvest($project, $harvestId);
            $query->where('harvest_id', $harvestId);
        }
        $entry = $query->lockForUpdate()->find($id) ?? throw new DomainRuleException('Entry unavailable.');

        return [$entry, $harvest];
    }

    public function review(
        User $actor,
        Project $project,
        ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry,
        bool $verify,
        ?string $reason = null,
        ?ProductionOperation $operation = null,
        ?string $version = null,
    ): void {
        DB::transaction(function () use ($actor, $project, $entry, $verify, $reason, $operation, $version) {
            [$actor, $project] = $this->scoped($actor, $project, 'decideFinance');
            [$entry, $harvest] = $this->lockedEntry($project, $entry);
            $this->authorize($actor, 'verifyFinance', $entry);
            if ($operation?->previous($project, $actor) === $entry->id) {
                $this->status->ensure($actor, $project, 'history');

                return;
            }
            $this->status->ensure($actor, $project, 'finance', $entry instanceof ProjectExpense ? $entry : null);
            $this->requireVersion($entry, $version);
            if ($entry->status !== FinanceVerificationStatus::PendingVerification) {
                throw new DomainRuleException('Only pending entries can be reviewed.');
            }
            if (! $this->independentEntries($entry->newQuery(), $actor, $project->id)->whereKey($entry->id)->exists()) {
                throw new DomainRuleException('Independent review is required. Check author and editor history.');
            }
            if ($verify && $harvest) {
                $this->reserveEntry($harvest, $entry);
            }
            $old = $this->snapshot($entry);
            $entry->status = $verify ? FinanceVerificationStatus::Verified : FinanceVerificationStatus::Returned;
            $entry->acceptance_method = $verify ? FinanceAcceptance::Independent : null;
            $entry->entry_version = (string) Str::uuid7();
            $entry->reviewed_by = $actor->id;
            $entry->review_reason = $verify && $reason === null ? null : $this->text($reason, 'review reason');
            $this->stamp($entry, 'reviewed_at');
            $entry->save();
            $this->audit->write($actor, $project,
                $verify ? 'finance_verified' : 'finance_returned', $entry, now('Asia/Manila')->toDateString(), $entry->review_reason,
                $old, $this->snapshot($entry) + ($operation?->metadata() ?? []), $actor->recognizedRole());
        });
    }

    public function resubmit(
        User $actor,
        Project $project,
        ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry,
        array $changes = [],
        ?string $reason = null,
        ?string $foUnavailableReason = null,
        ?ProductionOperation $operation = null,
        ?string $revisionReason = null,
        ?string $version = null,
        ?UploadedFile $evidence = null,
    ): void {
        $this->revise($actor, $project, $entry, $changes, $revisionReason, $operation, $version, $evidence, $reason, $foUnavailableReason);
    }

    public function correct(
        User $actor,
        Project $project,
        ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry,
        array $changes,
        string $reason,
        ?ProductionOperation $operation = null,
        ?string $version = null,
        ?UploadedFile $evidence = null,
    ): void {
        $this->revise($actor, $project, $entry, $changes, $reason, $operation, $version, $evidence, direct: true);
    }

    private function revise(
        User $actor,
        Project $project,
        ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry,
        array $changes,
        ?string $reason,
        ?ProductionOperation $operation,
        ?string $version,
        ?UploadedFile $evidence,
        ?string $fallback = null,
        ?string $foUnavailable = null,
        bool $direct = false,
    ): void {
        PrivateEvidence::transaction(function (PrivateEvidence $uploads) use ($actor, $project, $entry, $changes, $reason, $operation, $version, $evidence, $fallback, $foUnavailable, $direct): void {
            [$actor, $project] = $this->scoped($actor, $project, $direct ? 'decideFinance' : 'recordFinance');
            [$entry, $harvest] = $this->lockedEntry($project, $entry);
            $today = now('Asia/Manila')->toDateString();
            $context = $direct ? [] : $this->recorderForChange($actor, $project, $today, $fallback, $foUnavailable);
            if ($operation?->previous($project, $actor) === $entry->id) {
                $this->status->ensure($actor, $project, 'history');

                return;
            }
            $this->requireVersion($entry, $version);
            if ($direct ? (! $this->canAcceptCorrection($actor, $entry) || $this->pendingChange($project, $entry) !== null) : ! $this->unresolvedEntry($entry)) {
                throw new DomainRuleException('This entry is unavailable for this correction.');
            }

            $reason = $this->text($reason, 'revision reason');
            $old = $this->snapshot($entry);
            $this->applyChanges($entry, $changes);
            if ($evidence && $entry instanceof ProjectHarvestSale) {
                $entry->evidence_key = $uploads->store($evidence, true);
            }
            $material = $entry->isDirty();
            if ($direct && ! $material) {
                throw new DomainRuleException('Change a value or the evidence before accepting a correction.');
            }
            $this->checkRevision($actor, $project, $entry, $harvest);
            $method = $direct ? FinanceAcceptance::FieldOfficerDirect
                : ($entry instanceof ProjectHarvestUse ? FinanceAcceptance::ImmediateUse : null);
            $this->setEntryState($entry, $method ? FinanceVerificationStatus::Verified : FinanceVerificationStatus::PendingVerification, $method);
            $this->audit->write($actor, $project, $direct ? 'finance_corrected' : 'finance_resubmitted', $entry, $today, $reason,
                $old, $this->snapshot($entry) + ['material_edit' => $material, 'substitution_reason' => $context['fallback_reason'] ?? null]
                    + ($operation?->metadata() ?? []), AssociationPosition::Treasurer);
        });
    }

    public function withdraw(User $actor, Project $project, ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry,
        string $reason, ?string $fallback, ?ProductionOperation $operation, string $version): void
    {
        DB::transaction(function () use ($actor, $project, $entry, $reason, $fallback, $operation, $version): void {
            [$actor, $project] = $this->scoped($actor, $project, 'recordFinance');
            [$entry] = $this->lockedEntry($project, $entry);
            $today = now('Asia/Manila')->toDateString();
            $context = $this->recorderForChange($actor, $project, $today, $fallback);
            if ($operation?->previous($project, $actor) === $entry->id) {
                return;
            }
            $this->requireVersion($entry, $version);
            if (! $this->unresolvedEntry($entry)) {
                throw new DomainRuleException('Only pending or returned entries can be withdrawn directly.');
            }
            $this->status->ensure($actor, $project, 'finance', $entry instanceof ProjectExpense ? $entry : null);
            $old = $this->snapshot($entry);
            $this->setEntryState($entry, FinanceVerificationStatus::Voided, null);
            $this->audit->write($actor, $project, 'finance_withdrawn', $entry, $today, $this->text($reason, 'withdrawal reason'),
                $old, $this->snapshot($entry) + ['substitution_reason' => $context['fallback_reason']] + ($operation?->metadata() ?? []), AssociationPosition::Treasurer);
        });
    }

    public function propose(User $actor, Project $project, ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry, string $kind,
        array $changes, string $reason, ?string $fallback, ?ProductionOperation $operation, string $version, ?UploadedFile $evidence): void
    {
        PrivateEvidence::transaction(function (PrivateEvidence $uploads) use ($actor, $project, $entry, $kind, $changes, $reason, $fallback, $operation, $version, $evidence): void {
            [$actor, $project] = $this->scoped($actor, $project, 'recordFinance');
            [$entry, $harvest] = $this->lockedEntry($project, $entry);
            $today = now('Asia/Manila')->toDateString();
            $context = $this->recorderForChange($actor, $project, $today, $fallback);
            if ($operation?->previous($project, $actor)) {
                return;
            }
            $this->requireVersion($entry, $version);
            if ($entry instanceof ProjectHarvestUse || $entry->status !== FinanceVerificationStatus::Verified
                || $this->pendingChange($project, $entry) !== null || ! in_array($kind, ['correction', 'withdrawal'], true)) {
                throw new DomainRuleException('This entry cannot accept a new change request.');
            }
            $this->status->ensure($actor, $project, 'finance', $entry instanceof ProjectExpense ? $entry : null);
            $proposal = null;
            if ($kind === 'correction') {
                $this->applyChanges($entry, $changes);
                if ($evidence && $entry instanceof ProjectHarvestSale) {
                    $entry->evidence_key = $uploads->store($evidence, true);
                }
                $proposal = $entry->getDirty();
                if ($proposal === []) {
                    throw new DomainRuleException('Change a value or the evidence before requesting correction.');
                }
                $this->checkRevision($actor, $project, $entry, $harvest);
            }
            $change = new ProjectFinanceChange;
            $change->forceFill([
                'project_id' => $project->id,
                'sale_id' => $entry instanceof ProjectHarvestSale ? $entry->id : null,
                'expense_id' => $entry instanceof ProjectExpense ? $entry->id : null,
                'kind' => $kind,
                'entry_version' => $entry->entry_version ?? $entry->id,
                'reason' => $this->text($reason, 'request reason'),
                'fallback_reason' => $context['fallback_reason'],
                'proposed_values' => $proposal,
                'requested_by' => $actor->id,
            ])->save();
            $this->audit->write($actor, $project, 'finance_change_requested', $change, $today, $change->reason,
                new: ['entry_id' => $entry->id, 'kind' => $kind, 'substitution_reason' => $change->fallback_reason] + ($operation?->metadata() ?? []),
                capacity: AssociationPosition::Treasurer);
        });
    }

    public function decideChange(User $actor, Project $project, ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry,
        string $changeId, bool $approve, string $reason, ?ProductionOperation $operation): void
    {
        DB::transaction(function () use ($actor, $project, $entry, $changeId, $approve, $reason, $operation): void {
            [$actor, $project] = $this->scoped($actor, $project, 'decideFinance');
            [$entry, $harvest] = $this->lockedEntry($project, $entry);
            if ($operation?->previous($project, $actor) === $changeId) {
                return;
            }
            $this->status->ensure($actor, $project, 'finance', $entry instanceof ProjectExpense ? $entry : null);
            $change = $this->pendingChange($project, $entry);
            if ($change === null || $change->id !== $changeId || $change->requested_by === $actor->id) {
                throw new DomainRuleException('This request has changed, or requires an independent Field Officer.');
            }

            $today = now('Asia/Manila')->toDateString();
            $reason = $this->text($reason, 'decision reason');
            if ($approve) {
                $this->applyApprovedChange($actor, $project, $entry, $harvest, $change, $reason, $today);
            }
            $change->status = $approve ? 'approved' : 'declined';
            $change->decision_reason = $reason;
            $change->decided_by = $actor->id;
            $this->stamp($change, 'decided_at');
            $change->save();
            $this->audit->write($actor, $project, $approve ? 'finance_change_approved' : 'finance_change_declined', $change,
                $today, $reason, ['status' => 'pending'], ['status' => $change->status, 'entry_id' => $entry->id] + ($operation?->metadata() ?? []));
        });
    }

    private function applyApprovedChange(User $actor, Project $project, Model $entry, ?ProjectHarvest $harvest, ProjectFinanceChange $change, string $reason, string $today): void
    {
        $this->requireVersion($entry, $change->entry_version);
        if ($entry->status !== FinanceVerificationStatus::Verified) {
            throw new DomainRuleException('The official entry changed. Review the current record.');
        }
        $old = $this->snapshot($entry);
        if ($change->kind === 'correction') {
            $entry->forceFill($change->proposed_values);
            $this->checkRevision($actor, $project, $entry, $harvest);
            $this->setEntryState($entry, FinanceVerificationStatus::Verified, FinanceAcceptance::Independent, $actor, $reason);
        } else {
            $this->setEntryState($entry, FinanceVerificationStatus::Voided, null, $actor, $reason);
        }
        $this->audit->write($actor, $project, 'finance_change_applied', $entry, $today, $reason, $old, $this->snapshot($entry) + ['change_id' => $change->id]);
    }

    public function pendingChange(Project $project, Model $entry): ?ProjectFinanceChange
    {
        if (! ($entry instanceof ProjectHarvestSale || $entry instanceof ProjectExpense)) {
            return null;
        }

        return ProjectFinanceChange::query()->where('project_id', $project->id)
            ->where($entry instanceof ProjectHarvestSale ? 'sale_id' : 'expense_id', $entry->id)
            ->where('status', 'pending')->first();
    }

    private function applyChanges(Model $entry, array $changes): void
    {
        $fields = match (true) {
            $entry instanceof ProjectExpense => ['amount', 'category', 'incurred_on'],
            $entry instanceof ProjectHarvestSale => ['quantity_sold', 'unit_price', 'sale_date', 'buyer'],
            default => ['quantity_used', 'purpose', 'used_on'],
        };
        foreach ($changes as $field => $value) {
            if (! in_array($field, $fields, true)) {
                throw new DomainRuleException('Invalid financial change.');
            }
            $entry->$field = match ($field) {
                'amount', 'unit_price' => $this->money($value),
                'quantity_sold', 'quantity_used' => $this->quantity($value),
                'category' => $this->text($value, 'category', 100),
                'buyer' => $value === null ? null : $this->text($value, 'buyer', 150),
                'purpose' => $value instanceof HarvestUsePurpose ? $value : throw new DomainRuleException('Select a use.'),
                default => $this->date($value),
            };
        }
    }

    private function checkRevision(User $actor, Project $project, Model $entry, ?ProjectHarvest $harvest): void
    {
        $this->status->ensure($actor, $project, 'finance', $entry instanceof ProjectExpense ? $entry : null);
        if ($harvest) {
            $this->reserveEntry($harvest, $entry);
        } elseif (ProjectInvestmentPlan::query()->where('expense_id', $entry->id)
            ->where('planned_on', '<', $entry->incurred_on->toDateString())->exists()) {
            throw new DomainRuleException('The purchase cannot follow its investment.');
        }
    }

    private function setEntryState(Model $entry, FinanceVerificationStatus $status, ?FinanceAcceptance $method, ?User $reviewer = null, ?string $reason = null): void
    {
        $entry->forceFill([
            'status' => $status,
            'acceptance_method' => $method,
            'entry_version' => (string) Str::uuid7(),
            'reviewed_by' => $reviewer?->id,
            'reviewed_at' => null,
            'review_reason' => $reason,
        ]);
        if ($reviewer) {
            $this->stamp($entry, 'reviewed_at');
        }
        $entry->save();
    }

    private function requireVersion(Model $entry, ?string $version): void
    {
        if ($version !== null && $version !== ($entry->entry_version ?? $entry->id)) {
            throw new DomainRuleException('This financial entry changed. Refresh it before submitting again.');
        }
    }

    private function unresolvedEntry(Model $entry): bool
    {
        return in_array($entry->status, [FinanceVerificationStatus::PendingVerification, FinanceVerificationStatus::Returned], true);
    }

    private function canAcceptCorrection(User $actor, Model $entry): bool
    {
        return ! ($entry instanceof ProjectHarvestUse) && ($entry->status === FinanceVerificationStatus::Returned
            || ($entry->status === FinanceVerificationStatus::Verified && $entry->acceptance_method === FinanceAcceptance::FieldOfficerDirect
                && $entry->recorded_by === $actor->id));
    }

    private function recorderForChange(User $actor, Project $project, string $today, ?string $fallback, ?string $foUnavailable = null): array
    {
        if ($actor->recognizedRole() !== AccountRole::AssociationMember) {
            throw new DomainRuleException('Only the current Treasurer or authorized substitute can request this change.');
        }

        return $this->treasurer($actor, $project, $today, $fallback, $foUnavailable);
    }

    private function reserveEntry(ProjectHarvest $harvest, ProjectHarvestSale|ProjectHarvestUse $entry): void
    {
        $this->reserve($harvest, ($entry->sale_date ?? $entry->used_on)->toDateString(), $entry->quantity_sold ?? $entry->quantity_used, $entry);
    }

    private function independentEntries(Builder $entries, User $actor, string|Expression $projectId): Builder
    {
        // Apply the same immutable authorship rules to the queue and the locked review.
        $table = $entries->getModel()->getTable();
        $history = ProjectAuditLog::query()->selectRaw('1')
            ->where('project_id', $projectId)->where('record_type', $table)
            ->whereColumn('record_id', "$table.id")
            ->whereIn('action', ['finance_submitted', 'finance_resubmitted', 'finance_corrected']);
        $entries->where('recorded_by', '<>', $actor->id)
            ->whereExists((clone $history)->where('action', 'finance_submitted')->whereColumn('actor_id', "$table.recorded_by"))
            ->whereNotExists((clone $history)->where('actor_id', $actor->id));

        return $entries;
    }

    public function history(User $actor, Project $project, FinanceEntryType $type, ?string $id = null, bool $pending = false): Paginator|Model
    {
        return DB::transaction(function () use ($actor, $project, $type, $id, $pending) {
            [$actor, $project] = $this->scoped($actor, $project, $pending ? 'reviewFinance' : 'view');
            $this->status->ensure($actor, $project, 'history');
            $records = $type->records($project)->withCasts([
                'sale_date' => 'date:Y-m-d', 'used_on' => 'date:Y-m-d', 'incurred_on' => 'date:Y-m-d', 'planned_on' => 'date:Y-m-d',
            ]);

            if ($id !== null) {
                $private = $actor->can('recordFinance', $project);
                $entry = $records->findOrFail($id, $type->fields(detail: true, includePrivate: $private));
                if ($private && $entry instanceof ProjectHarvestSale) {
                    $entry->setAttribute('has_evidence', $entry->evidence_key !== null);
                }

                return $entry;
            }
            if ($pending) {
                $this->pendingEntries($records, $actor, $project, $type);
            }

            return $records->orderByDesc('submitted_at')->orderByDesc('id')->simplePaginate(25, $type->fields(detail: false));
        });
    }

    private function pendingEntries(Builder $records, User $actor, Project $project, FinanceEntryType $type): void
    {
        if ($project->workflow_status === ProjectStatus::Completed
            || ($project->workflow_status === ProjectStatus::NotStarted && $type !== FinanceEntryType::Expenses)) {
            $records->whereRaw('1 = 0');

            return;
        }
        if ($project->workflow_status === ProjectStatus::NotStarted) {
            $this->status->preparationExpenses($records);
        }
        if (in_array($type, [FinanceEntryType::Sales, FinanceEntryType::Uses], true)) {
            $records->whereHas('harvest', fn (Builder $harvest) => $harvest->whereNull('voided_at'));
        }

        $this->awaitingReview($records, $actor, $project->id, $type);
    }

    /** Correlated with the dashboard's scoped projects query. */
    public function dashboardEntries(User $actor, FinanceEntryType $type, bool $review): Builder
    {
        $records = match ($type) {
            FinanceEntryType::Expenses => ProjectExpense::query()->whereColumn('project_id', 'projects.id')
                ->where(function (Builder $eligible): void {
                    $eligible->where('projects.implementation_status', '<>', ProjectStatus::NotStarted)
                        ->orWhere(fn (Builder $expenses) => $this->status->preparationExpenses($expenses));
                }),
            FinanceEntryType::Sales, FinanceEntryType::Uses => ($type === FinanceEntryType::Sales
                ? ProjectHarvestSale::query() : ProjectHarvestUse::query())
                ->where('projects.implementation_status', '<>', ProjectStatus::NotStarted)
                ->whereHas('harvest', fn (Builder $harvest) => $harvest->whereColumn('project_id', 'projects.id')->whereNull('voided_at')),
        };

        if ($review) {
            $this->awaitingReview($records, $actor, DB::raw('projects.id'), $type);
        } else {
            $records->where('status', FinanceVerificationStatus::Returned);
        }

        return $records;
    }

    private function awaitingReview(Builder $records, User $actor, string|Expression $projectId, FinanceEntryType $type): void
    {
        $records->where(function (Builder $eligible) use ($actor, $projectId, $type): void {
            $eligible->where(fn (Builder $entries) => $this->independentEntries(
                $entries->where('status', FinanceVerificationStatus::PendingVerification), $actor, $projectId,
            ));
            if ($type === FinanceEntryType::Sales || $type === FinanceEntryType::Expenses) {
                $column = $type === FinanceEntryType::Sales ? 'sale_id' : 'expense_id';
                $eligible->orWhereExists(ProjectFinanceChange::query()->selectRaw('1')->where('project_id', $projectId)
                    ->where('status', 'pending')->where('requested_by', '<>', $actor->id)
                    ->whereColumn($column, $eligible->getModel()->qualifyColumn('id'))->toBase());
            }
        });
    }

    public function workspaceRecords(User $actor, Project $project, FinanceEntryType $type, bool $pending, ?ProjectProductionCycle $cycle): LengthAwarePaginator
    {
        abort_unless($actor->can($pending ? 'reviewFinance' : 'view', $project), 404);
        $records = $this->workspaceQuery($project, $type, $cycle);
        if ($pending) {
            $this->pendingEntries($records, $actor, $project, $type);
            $records->with('recordedBy:id,first_name,last_name');
        }

        return $records->orderByDesc('submitted_at')->orderByDesc('id')
            ->paginate(15, [...$type->fields(detail: false), 'recorded_by'], 'finance_page');
    }

    public function workspaceEntry(User $actor, Project $project, FinanceEntryType $type, string $id, ?ProjectProductionCycle $cycle): Model
    {
        abort_unless($actor->can('view', $project), 404);

        return $this->workspaceQuery($project, $type, $cycle)
            ->with('recordedBy:id,first_name,last_name')
            ->when($type !== FinanceEntryType::Investments, fn (Builder $query) => $query->with('reviewedBy:id,first_name,last_name'))
            ->findOrFail($id, $type->fields(detail: true, includePrivate: $actor->can('recordFinance', $project)));
    }

    private function workspaceQuery(Project $project, FinanceEntryType $type, ?ProjectProductionCycle $cycle): Builder
    {
        $records = $type->records($project);
        if (in_array($type, [FinanceEntryType::Sales, FinanceEntryType::Uses], true)) {
            return $records->with('harvest.cycle.unit.site')
                ->when($cycle, fn (Builder $query) => $query->whereHas('harvest', fn (Builder $harvest) => $harvest->where('cycle_id', $cycle->id)));
        }

        return $records->with('cycle.unit.site')
            ->when($cycle, fn (Builder $query) => $query->where('cycle_id', $cycle->id));
    }

    public function workspaceActions(User $actor, Project $project, FinanceEntryType $type, Model $entry, ?ProjectFinanceChange $change): array
    {
        if ($type === FinanceEntryType::Investments || $entry->status === FinanceVerificationStatus::Voided) {
            return [];
        }

        if ($entry->harvest?->voided_at || ! $this->status->allows($project, 'finance', $entry instanceof ProjectExpense ? $entry : null)) {
            return [];
        }

        $actions = [];
        if ($actor->can('decideFinance', $project) && $entry->status === FinanceVerificationStatus::PendingVerification) {
            $query = $type->records($project)->whereKey($entry->id);
            $this->pendingEntries($query, $actor, $project, $type);
            if ($query->exists()) {
                $actions[] = 'review';
            }
        }
        if ($actor->recognizedRole() === AccountRole::AssociationMember && $actor->can('recordFinance', $project)) {
            if ($this->unresolvedEntry($entry)) {
                $actions = [...$actions, 'resubmit', 'withdraw'];
            } elseif ($change === null && $type !== FinanceEntryType::Uses) {
                $actions = [...$actions, 'propose-correction', 'propose-withdrawal'];
            }
        }
        if ($actor->can('decideFinance', $project)) {
            if ($change === null && $this->canAcceptCorrection($actor, $entry)) {
                $actions[] = 'correct';
            }
            if ($change && $change->requested_by !== $actor->id) {
                $actions = [...$actions, 'approve-change', 'decline-change'];
            }
        }

        return $actions;
    }

    public function harvestAllocation(User $actor, Project $project, ProjectHarvest $harvest): ?array
    {
        if ($harvest->voided_at || $actor->cannot('view', $project) || $harvest->project_id !== $project->id) {
            return null;
        }

        $available = $this->available($harvest);

        return [
            'available_kg' => (string) $available,
            'can_record' => $available->isPositive() && $actor->can('recordFinance', $project) && $this->status->allows($project, 'finance')
                && ! FallbackContext::fieldOfficerBlocked($actor, $project, AssociationPosition::Treasurer),
        ];
    }

    public function evidence(User $actor, Project $project, string $saleId, ?string $changeId = null): ?string
    {
        return DB::transaction(function () use ($actor, $project, $saleId, $changeId) {
            [$actor, $project] = $this->scoped($actor, $project, 'recordFinance');
            $this->status->ensure($actor, $project, 'history');

            $sale = FinanceEntryType::Sales->records($project)->findOrFail($saleId);
            if ($changeId !== null) {
                $change = ProjectFinanceChange::query()->where('project_id', $project->id)->where('sale_id', $sale->id)->findOrFail($changeId);

                return $change->proposed_values['evidence_key'] ?? null;
            }

            return $sale->evidence_key;
        });
    }

    public function summary(User $actor, Project $project, ProjectProductionCycle $cycle, bool $workspace = false): array
    {
        return DB::transaction(function () use ($actor, $project, $cycle, $workspace) {
            [$actor, $project] = $this->scoped($actor, $project);
            $this->status->ensure($actor, $project, 'history');
            $cycle = $this->lockedCycle($project, $cycle);
            $harvests = $cycle->harvests()->effective()->get();
            $sold = ProjectHarvestSale::query()->whereIn('harvest_id', $harvests->modelKeys())
                ->whereIn('status', self::SALE_RESERVATIONS)
                ->groupBy('harvest_id')
                ->selectRaw('harvest_id, sum(quantity_sold) as kg')->toBase()->pluck('kg', 'harvest_id');
            $used = ProjectHarvestUse::query()->whereIn('harvest_id', $harvests->modelKeys())
                ->whereIn('status', self::RESERVED)
                ->groupBy('harvest_id')
                ->selectRaw('harvest_id, sum(quantity_used) as kg')->toBase()->pluck('kg', 'harvest_id');
            $sales = self::verifiedSales($project->id)->whereIn('harvest_id', $harvests->modelKeys());
            $gross = BigDecimal::of($sales->sum('gross_revenue'))->toScale(2);
            $linked = ProjectInvestmentPlan::query()->where('cycle_id', $cycle->id)->select('expense_id');
            $plannedPurchases = ProjectExpense::query()->whereIn('id', clone $linked)->whereNotNull('input_id')->select('input_id');
            $cost = ProjectExpense::query()
                ->where('project_id', $project->id)
                ->where(fn ($q) => $q
                    ->where('cycle_id', $cycle->id)->orWhereIn('id', $linked)
                    ->orWhere(fn ($replacement) => $replacement->whereNull('cycle_id')->whereIn('input_id', $plannedPurchases)))
                ->where('status', FinanceVerificationStatus::Verified)
                ->sum('amount');
            $uses = ProjectHarvestUse::query()
                ->whereIn('harvest_id', $harvests->modelKeys())
                ->where('status', FinanceVerificationStatus::Verified)
                ->groupBy('purpose')
                ->selectRaw('purpose, sum(quantity_used) as kg')->toBase()->pluck('kg', 'purpose')->all();

            $summary = ['available_kg' => $harvests->mapWithKeys(fn ($h) => [$h->id => (string) BigDecimal::of($h->quantity)->minus($sold->get($h->id, 0))->minus($used->get($h->id, 0))])->all(), 'uses_kg' => $uses,
                'gross' => (string) $gross, 'net' => $cycle->funding_source === ProjectFundingSource::Association ? (string) $gross->minus($cost) : null,
                'income_status' => $gross->isPositive() ? 'Income Generating' : ($harvests->contains(fn ($h) => BigDecimal::of($h->quantity)->isPositive()) ? 'Harvest Without Sales' : null)];

            if (! $workspace) {
                return $summary;
            }

            $summary['total_kg'] = (string) $harvests->reduce(fn (BigDecimal $total, ProjectHarvest $harvest) => $total->plus($harvest->quantity), BigDecimal::zero());
            $summary['expenses'] = (string) BigDecimal::of($cost)->toScale(2);
            $summary['allocations'] = $harvests->map(fn (ProjectHarvest $harvest) => [
                'id' => $harvest->id,
                'date' => $harvest->harvest_date->toDateString(),
                'kind' => $harvest->kind->value,
                'total' => $harvest->quantity,
                'sold' => $sold->get($harvest->id, '0'),
                'used' => $used->get($harvest->id, '0'),
                'available' => $summary['available_kg'][$harvest->id],
            ]);
            if ($cycle->funding_source !== ProjectFundingSource::Association) {
                $summary['gross'] = $summary['income_status'] = null;
            }

            return $summary;
        });
    }
}
