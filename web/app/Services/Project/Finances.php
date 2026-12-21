<?php

namespace App\Services\Project;

use App\Models\AccountRole;
use App\Models\AssociationPosition;
use App\Models\FinanceVerificationStatus;
use App\Models\HarvestUsePurpose;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectHarvestUse;
use App\Models\ProjectInput;
use App\Models\ProjectInvestmentPlan;
use App\Models\ProjectProductionCycle;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class Finances
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit, private FallbackContext $fallback) {}

    private const RESERVED = [FinanceVerificationStatus::PendingVerification, FinanceVerificationStatus::Verified];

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
    ): ProjectHarvestSale {
        return $this->allocate($actor, $project, $harvest, $date, $kg, new ProjectHarvestSale, [
            'sale_date' => $date, 'unit_price' => $this->money($price), 'buyer' => $buyer === null ? null : $this->text($buyer, 'buyer', 150),
        ], $reason, $foUnavailableReason, $evidence);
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
    ): ProjectHarvestUse {
        return $this->allocate($actor, $project, $harvest, $date, $kg, new ProjectHarvestUse, ['used_on' => $date, 'purpose' => $purpose], $reason, $foUnavailableReason);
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
    ): Model {
        return PrivateEvidence::transaction(function (PrivateEvidence $uploads) use ($actor, $project, $harvest, $date, $kg, $entry, $fields, $reason, $foUnavailableReason, $evidence) {
            [$actor, $project] = $this->scoped($actor, $project);
            $this->status->ensure($actor, $project, 'finance');
            $context = $this->treasurer($actor, $project, $date, $reason, $foUnavailableReason);
            $harvest = $this->harvest($project, $this->recordId($harvest));
            $quantity = $this->quantity($kg);
            $this->reserve($harvest, $date, $quantity);
            if ($evidence) {
                $entry->evidence_key = $uploads->store($evidence, true);
            }
            $column = $entry instanceof ProjectHarvestSale ? 'quantity_sold' : 'quantity_used';
            $entry->forceFill($fields + ['harvest_id' => $harvest->id, $column => $quantity]);

            return $this->submit($actor, $project, $entry, $date, $context);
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
        $sold = ProjectHarvestSale::query()->where('harvest_id', $harvest->id)->whereIn('status', self::RESERVED)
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
    ): ProjectExpense {
        return DB::transaction(function () use ($actor, $project, $date, $category, $amount, $input, $cycle, $reason, $foUnavailableReason) {
            [$actor, $project] = $this->scoped($actor, $project);
            $context = $this->treasurer($actor, $project, $date, $reason, $foUnavailableReason);
            if (! $input && ! $cycle) {
                throw new DomainRuleException('Link an input or cycle.');
            }
            if ($input) {
                $input = ProjectInput::query()
                    ->where('project_id', $project->id)
                    ->whereNull('voided_at')
                    ->where('funding_source', ProjectFundingSource::Association)
                    ->lockForUpdate()->find($this->recordId($input));
                if (! $input || ProjectExpense::query()->where('input_id', $input->id)->exists()) {
                    throw new DomainRuleException('Select an unlinked association purchase.');
                }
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

            return $this->submit($actor, $project, $entry, $date, $context);
        });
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
    ): ProjectInvestmentPlan {
        return DB::transaction(function () use ($actor, $project, $date, $source, $amount, $expense, $reason, $foUnavailableReason) {
            [$actor, $project] = $this->scoped($actor, $project);
            $this->status->ensure($actor, $project, 'stocking');
            $context = $this->treasurer($actor, $project, $date, $reason, $foUnavailableReason);
            if ($expense) {
                $expense = ProjectExpense::query()
                    ->where('project_id', $project->id)
                    ->whereNull('cycle_id')
                    ->whereIn('status', self::RESERVED)
                    ->where('incurred_on', '<=', $date)
                    ->lockForUpdate()->find($this->recordId($expense));
                if (! $expense
                    || $amount !== null
                    || $source !== null
                    || ProjectInvestmentPlan::query()->where('expense_id', $expense->id)->exists()) {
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
                new: $plan->only(['planned_on', 'amount', 'expense_id', 'covered_role']),
                capacity: AssociationPosition::Treasurer);

            return $plan;
        });
    }

    private function submit(User $actor, Project $project, Model $entry, string $date, array $context): Model
    {
        $entry->forceFill($context + ['status' => FinanceVerificationStatus::PendingVerification])->save();
        $this->audit->write($actor, $project, 'finance_submitted', $entry, $date, $context['fallback_reason'],
            new: $this->snapshot($entry), capacity: AssociationPosition::Treasurer);

        return $entry;
    }

    private function snapshot(Model $entry): array
    {
        $values = Arr::only($entry->getAttributes(), [
            'project_id', 'input_id', 'cycle_id', 'harvest_id', 'incurred_on', 'category', 'amount',
            'quantity_sold', 'unit_price', 'sale_date', 'quantity_used', 'purpose', 'used_on',
            'status', 'recorded_by', 'covered_role', 'reviewed_by', 'reviewed_at',
        ]);
        if ($entry instanceof ProjectHarvestSale) {
            $values['buyer_recorded'] = $entry->buyer !== null;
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
    ): void {
        DB::transaction(function () use ($actor, $project, $entry, $verify, $reason) {
            [$actor, $project] = $this->scoped($actor, $project);
            [$entry, $harvest] = $this->lockedEntry($project, $entry);
            $this->authorize($actor, 'verifyFinance', $entry);
            $this->status->ensure($actor, $project, 'finance', $entry instanceof ProjectExpense ? $entry : null);
            if ($entry->status !== FinanceVerificationStatus::PendingVerification) {
                throw new DomainRuleException('Only pending entries can be reviewed.');
            }
            // Use immutable role snapshots even after assignment and account changes.
            $history = ProjectAuditLog::query()
                ->where('project_id', $project->id)
                ->where('record_type', $entry->getTable())
                ->where('record_id', $entry->id)
                ->whereIn('action', ['finance_submitted', 'finance_resubmitted', 'finance_corrected'])->get();
            $materialHistory = $history
                ->reject(fn ($row) => $row->action === 'finance_resubmitted' && ($row->new_values['material_edit'] ?? true) === false);
            if (! $history->contains(fn ($row) => $row->action === 'finance_submitted' && $row->actor_id === $entry->recorded_by)
                || $entry->recorded_by === $actor->id
                || $history->contains('actor_id', $actor->id)
                || ($actor->recognizedRole() !== AccountRole::Admin && $materialHistory->contains('actor_role', AccountRole::FieldOfficer->value))) {
                throw new DomainRuleException('Independent review is required. Check author and editor history.');
            }
            if ($verify && $harvest) {
                $this->reserveEntry($harvest, $entry);
            }
            $old = $this->snapshot($entry);
            $entry->status = $verify ? FinanceVerificationStatus::Verified : FinanceVerificationStatus::Returned;
            $entry->reviewed_by = $actor->id;
            $entry->review_reason = $verify && $reason === null ? null : $this->text($reason, 'review reason');
            $this->stamp($entry, 'reviewed_at');
            $entry->save();
            $this->audit->write($actor, $project,
                $verify ? 'finance_verified' : 'finance_returned', $entry, now('Asia/Manila')->toDateString(), $entry->review_reason,
                $old, $this->snapshot($entry), $actor->recognizedRole());
        });
    }

    public function resubmit(
        User $actor,
        Project $project,
        ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry,
        array $changes = [],
        ?string $reason = null,
        ?string $foUnavailableReason = null,
    ): void {
        $this->revise($actor, $project, $entry, $changes, null, $reason, $foUnavailableReason);
    }

    public function correct(
        User $actor,
        Project $project,
        ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry,
        array $changes,
        string $reason,
    ): void {
        $this->revise($actor, $project, $entry, $changes, $this->text($reason, 'correction reason'), null, null);
    }

    private function revise(
        User $actor,
        Project $project,
        ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry,
        array $changes,
        ?string $correction,
        ?string $reason,
        ?string $foUnavailableReason,
    ): void {
        DB::transaction(function () use ($actor, $project, $entry, $changes, $correction, $reason, $foUnavailableReason) {
            [$actor, $project] = $this->scoped($actor, $project, $correction !== null ? 'correctEntry' : 'view');
            [$entry, $harvest] = $this->lockedEntry($project, $entry);
            if ($entry->status === FinanceVerificationStatus::Voided
                || ($correction === null && $entry->status !== FinanceVerificationStatus::Returned)) {
                throw new DomainRuleException('This entry cannot be resubmitted.');
            }
            $old = $this->snapshot($entry);
            if ($entry->review_reason !== null) {
                $old['review_reason'] = $entry->review_reason;
            }
            $today = now('Asia/Manila')->toDateString();
            $context = $correction === null ? $this->treasurer($actor, $project, $today, $reason, $foUnavailableReason) : [];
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
            $material = $entry->isDirty($fields);
            if ($correction === null && $material) {
                throw new DomainRuleException('Only an administrator can change financial values through a correction.');
            }
            if ($correction !== null && ! $material) {
                throw new DomainRuleException('Change a financial value before correcting an entry.');
            }
            $this->status->ensure($actor, $project, 'finance', $entry instanceof ProjectExpense ? $entry : null);
            $buyerChanged = $entry->isDirty('buyer');
            if ($harvest) {
                $this->reserveEntry($harvest, $entry);
            } elseif (ProjectInvestmentPlan::query()
                ->where('expense_id', $entry->id)
                ->where('planned_on', '<', $entry->incurred_on->toDateString())->exists()) {
                throw new DomainRuleException('The purchase cannot follow its investment.');
            }
            $entry->forceFill([
                'status' => FinanceVerificationStatus::PendingVerification,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'review_reason' => null,
            ])->save();
            $this->audit->write($actor, $project,
                $correction !== null ? 'finance_corrected' : 'finance_resubmitted', $entry, $today, $correction ?? $context['fallback_reason'],
                $old, $this->snapshot($entry) + ['material_edit' => $material]
                    + ($correction === null ? ['resubmission' => Arr::only($context, ['recorded_by', 'covered_role'])] : [])
                    + ($buyerChanged ? ['buyer_changed' => true] : []),
                $correction === null ? AssociationPosition::Treasurer : $actor->recognizedRole());
        });
    }

    private function reserveEntry(ProjectHarvest $harvest, ProjectHarvestSale|ProjectHarvestUse $entry): void
    {
        $this->reserve($harvest, ($entry->sale_date ?? $entry->used_on)->toDateString(), $entry->quantity_sold ?? $entry->quantity_used, $entry);
    }

    public function summary(User $actor, Project $project, ProjectProductionCycle $cycle): array
    {
        return DB::transaction(function () use ($actor, $project, $cycle) {
            [$actor, $project] = $this->scoped($actor, $project);
            $cycle = $this->lockedCycle($project, $cycle);
            $harvests = $cycle->harvests()->whereNull('voided_at')->get();
            $sold = ProjectHarvestSale::query()->whereIn('harvest_id', $harvests->modelKeys())
                ->whereIn('status', self::RESERVED)
                ->groupBy('harvest_id')
                ->selectRaw('harvest_id, sum(quantity_sold) as kg')->toBase()->pluck('kg', 'harvest_id');
            $used = ProjectHarvestUse::query()->whereIn('harvest_id', $harvests->modelKeys())
                ->whereIn('status', self::RESERVED)
                ->groupBy('harvest_id')
                ->selectRaw('harvest_id, sum(quantity_used) as kg')->toBase()->pluck('kg', 'harvest_id');
            $details = $actor->recognizedRole() !== AccountRole::AssociationMember || Gate::forUser($actor)->allows('recordFinance', $project);
            $sales = ProjectHarvestSale::query()
                ->whereIn('harvest_id', $harvests->modelKeys())
                ->where('status', FinanceVerificationStatus::Verified);
            $gross = BigDecimal::of($sales->sum('gross_revenue'))->toScale(2);
            $linked = ProjectInvestmentPlan::query()->where('cycle_id', $cycle->id)->select('expense_id');
            $cost = ProjectExpense::query()
                ->where('project_id', $project->id)
                ->where(fn ($q) => $q
                    ->where('cycle_id', $cycle->id)->orWhereIn('id', $linked))
                ->where('status', FinanceVerificationStatus::Verified)
                ->sum('amount');
            $uses = ProjectHarvestUse::query()
                ->whereIn('harvest_id', $harvests->modelKeys())
                ->whereIn('status', self::RESERVED)
                ->groupBy('purpose')
                ->selectRaw('purpose, sum(quantity_used) as kg')->toBase()->pluck('kg', 'purpose')->all();

            return ['available_kg' => $details ? $harvests->mapWithKeys(fn ($h) => [$h->id => (string) BigDecimal::of($h->quantity)->minus($sold->get($h->id, 0))->minus($used->get($h->id, 0))])->all() : null, 'uses_kg' => $uses,
                'gross' => (string) $gross, 'net' => $cycle->funding_source === ProjectFundingSource::Association ? (string) $gross->minus($cost) : null,
                'income_status' => $sales->exists() ? 'Income Generating' : ($harvests->contains(fn ($h) => BigDecimal::of($h->quantity)->isPositive()) ? 'Harvest Without Sales' : null)];
        });
    }
}
