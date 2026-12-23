<?php

namespace App\Services\Project;

use App\Models\AccountRole;
use App\Models\AssociationPosition;
use App\Models\FinanceEntryType;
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
use App\Models\ProjectStatus;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class Finances
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit, private FallbackContext $fallback) {}

    public const RESERVED = [FinanceVerificationStatus::PendingVerification, FinanceVerificationStatus::Verified];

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

            return $this->submit($actor, $project, $entry, $date, $context, $operation);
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
                new: $plan->only(['planned_on', 'amount', 'expense_id', 'covered_role']) + ($operation?->metadata() ?? []),
                capacity: AssociationPosition::Treasurer);

            return $plan;
        });
    }

    private function submit(User $actor, Project $project, Model $entry, string $date, array $context, ?ProductionOperation $operation): Model
    {
        $entry->forceFill($context + ['status' => FinanceVerificationStatus::PendingVerification])->save();
        $this->audit->write($actor, $project, 'finance_submitted', $entry, $date, $context['fallback_reason'],
            new: $this->snapshot($entry) + ($operation?->metadata() ?? []), capacity: AssociationPosition::Treasurer);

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
        ?ProductionOperation $operation = null,
    ): void {
        DB::transaction(function () use ($actor, $project, $entry, $verify, $reason, $operation) {
            [$actor, $project] = $this->scoped($actor, $project);
            [$entry, $harvest] = $this->lockedEntry($project, $entry);
            $this->authorize($actor, 'verifyFinance', $entry);
            if ($operation?->previous($project, $actor) === $entry->id) {
                $this->status->ensure($actor, $project, 'history');

                return;
            }
            $this->status->ensure($actor, $project, 'finance', $entry instanceof ProjectExpense ? $entry : null);
            if ($entry->status !== FinanceVerificationStatus::PendingVerification) {
                throw new DomainRuleException('Only pending entries can be reviewed.');
            }
            if (! $this->independentEntries($entry->newQuery(), $actor, $project)->whereKey($entry->id)->exists()) {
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
    ): void {
        $this->revise($actor, $project, $entry, $changes, null, $reason, $foUnavailableReason, $operation);
    }

    public function correct(
        User $actor,
        Project $project,
        ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry,
        array $changes,
        string $reason,
        ?ProductionOperation $operation = null,
    ): void {
        $this->revise($actor, $project, $entry, $changes, $this->text($reason, 'correction reason'), null, null, $operation);
    }

    private function revise(
        User $actor,
        Project $project,
        ProjectExpense|ProjectHarvestSale|ProjectHarvestUse $entry,
        array $changes,
        ?string $correction,
        ?string $reason,
        ?string $foUnavailableReason,
        ?ProductionOperation $operation,
    ): void {
        DB::transaction(function () use ($actor, $project, $entry, $changes, $correction, $reason, $foUnavailableReason, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, $correction !== null ? 'correctEntry' : 'view');
            [$entry, $harvest] = $this->lockedEntry($project, $entry);
            $today = now('Asia/Manila')->toDateString();
            $context = $correction === null ? $this->treasurer($actor, $project, $today, $reason, $foUnavailableReason) : [];
            if ($operation?->previous($project, $actor) === $entry->id) {
                $this->status->ensure($actor, $project, 'history');

                return;
            }
            if ($entry->status === FinanceVerificationStatus::Voided
                || ($correction === null && $entry->status !== FinanceVerificationStatus::Returned)) {
                throw new DomainRuleException('This entry cannot be resubmitted.');
            }
            $old = $this->snapshot($entry);
            if ($entry->review_reason !== null) {
                $old['review_reason'] = $entry->review_reason;
            }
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
                    + ($buyerChanged ? ['buyer_changed' => true] : []) + ($operation?->metadata() ?? []),
                $correction === null ? AssociationPosition::Treasurer : $actor->recognizedRole());
        });
    }

    private function reserveEntry(ProjectHarvest $harvest, ProjectHarvestSale|ProjectHarvestUse $entry): void
    {
        $this->reserve($harvest, ($entry->sale_date ?? $entry->used_on)->toDateString(), $entry->quantity_sold ?? $entry->quantity_used, $entry);
    }

    private function independentEntries(Builder $entries, User $actor, Project $project): Builder
    {
        // Apply the same immutable authorship rules to the queue and the locked review.
        $table = $entries->getModel()->getTable();
        $history = ProjectAuditLog::query()->selectRaw('1')
            ->where('project_id', $project->id)->where('record_type', $table)
            ->whereColumn('record_id', "$table.id")
            ->whereIn('action', ['finance_submitted', 'finance_resubmitted', 'finance_corrected']);
        $entries->where('recorded_by', '<>', $actor->id)
            ->whereExists((clone $history)->where('action', 'finance_submitted')->whereColumn('actor_id', "$table.recorded_by"))
            ->whereNotExists((clone $history)->where('actor_id', $actor->id));

        if ($actor->recognizedRole() !== AccountRole::Admin) {
            $entries->whereNotExists($history->where('actor_role', AccountRole::FieldOfficer)
                ->where(fn (Builder $audit) => $audit->where('action', '<>', 'finance_resubmitted')
                    ->orWhereNull('new_values->material_edit')->orWhere('new_values->material_edit', '<>', false)));
        }

        return $entries;
    }

    public function history(User $actor, Project $project, FinanceEntryType $type, ?string $id = null, bool $pending = false): Paginator|Model
    {
        return DB::transaction(function () use ($actor, $project, $type, $id, $pending) {
            [$actor, $project] = $this->scoped($actor, $project, $pending ? 'reviewFinance' : 'recordFinance');
            $this->status->ensure($actor, $project, 'history');
            $records = $type->records($project)->withCasts([
                'sale_date' => 'date:Y-m-d', 'used_on' => 'date:Y-m-d', 'incurred_on' => 'date:Y-m-d', 'planned_on' => 'date:Y-m-d',
            ]);

            if ($id !== null) {
                $entry = $records->findOrFail($id, $type->fields(detail: true));
                if ($entry instanceof ProjectHarvestSale) {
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

        $this->independentEntries($records->where('status', FinanceVerificationStatus::PendingVerification), $actor, $project);
    }

    public function workspaceRecords(User $actor, Project $project, FinanceEntryType $type, bool $pending, ?ProjectProductionCycle $cycle): LengthAwarePaginator
    {
        abort_unless($actor->can($pending ? 'reviewFinance' : 'recordFinance', $project), 404);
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
        abort_unless($actor->can('recordFinance', $project), 404);

        return $this->workspaceQuery($project, $type, $cycle)
            ->with('recordedBy:id,first_name,last_name')
            ->when($type !== FinanceEntryType::Investments, fn (Builder $query) => $query->with('reviewedBy:id,first_name,last_name'))
            ->findOrFail($id, $type->fields(detail: true));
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

    public function workspaceActions(User $actor, Project $project, FinanceEntryType $type, Model $entry): array
    {
        if ($type === FinanceEntryType::Investments || $entry->status === FinanceVerificationStatus::Voided) {
            return [];
        }

        if ($entry->harvest?->voided_at || ! $this->status->allows($project, 'finance', $entry instanceof ProjectExpense ? $entry : null)) {
            return [];
        }

        $actions = [];
        if ($actor->can('reviewFinance', $project)) {
            $query = $type->records($project)->whereKey($entry->id);
            $this->pendingEntries($query, $actor, $project, $type);
            if ($query->exists()) {
                $actions[] = 'review';
            }
        }
        if ($entry->status === FinanceVerificationStatus::Returned && $actor->can('recordFinance', $project)) {
            $actions[] = 'resubmit';
        }
        if ($actor->can('correctEntry', $project)) {
            $actions[] = 'correct';
        }

        return $actions;
    }

    public function harvestAllocation(User $actor, Project $project, ProjectHarvest $harvest): ?array
    {
        if ($harvest->voided_at || $actor->cannot('recordFinance', $project)) {
            return null;
        }

        $available = $this->available($harvest);

        return [
            'available_kg' => (string) $available,
            'can_record' => $available->isPositive() && $this->status->allows($project, 'finance'),
        ];
    }

    public function evidence(User $actor, Project $project, string $saleId): ?string
    {
        return DB::transaction(function () use ($actor, $project, $saleId) {
            [$actor, $project] = $this->scoped($actor, $project, 'recordFinance');
            $this->status->ensure($actor, $project, 'history');

            return FinanceEntryType::Sales->records($project)->findOrFail($saleId)->evidence_key;
        });
    }

    public function summary(User $actor, Project $project, ProjectProductionCycle $cycle, bool $workspace = false): array
    {
        return DB::transaction(function () use ($actor, $project, $cycle, $workspace) {
            [$actor, $project] = $this->scoped($actor, $project, $workspace ? 'recordFinance' : 'view');
            $this->status->ensure($actor, $project, 'history');
            $cycle = $this->lockedCycle($project, $cycle);
            $harvests = $cycle->harvests()->effective()->get();
            $sold = ProjectHarvestSale::query()->whereIn('harvest_id', $harvests->modelKeys())
                ->whereIn('status', self::RESERVED)
                ->groupBy('harvest_id')
                ->selectRaw('harvest_id, sum(quantity_sold) as kg')->toBase()->pluck('kg', 'harvest_id');
            $used = ProjectHarvestUse::query()->whereIn('harvest_id', $harvests->modelKeys())
                ->whereIn('status', self::RESERVED)
                ->groupBy('harvest_id')
                ->selectRaw('harvest_id, sum(quantity_used) as kg')->toBase()->pluck('kg', 'harvest_id');
            $details = $actor->recognizedRole() !== AccountRole::AssociationMember || Gate::forUser($actor)->allows('recordFinance', $project);
            $sales = self::verifiedSales($project->id)->whereIn('harvest_id', $harvests->modelKeys());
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

            $summary = ['available_kg' => $details ? $harvests->mapWithKeys(fn ($h) => [$h->id => (string) BigDecimal::of($h->quantity)->minus($sold->get($h->id, 0))->minus($used->get($h->id, 0))])->all() : null, 'uses_kg' => $uses,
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
