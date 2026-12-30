<?php

namespace App\Services\Project;

use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectInstallation;
use App\Models\ProjectInvestmentPlan;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectStatus;
use App\Models\ProjectStocking;
use App\Models\ProjectUnit;
use App\Models\ProjectUnitInspection;
use App\Models\ProjectUnitStatus;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class Stocking
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit, private FallbackContext $fallback, private ProductionCycles $cycles) {}

    public function record(
        User $actor,
        Project $project,
        ProjectUnit $unit,
        ProjectInput $input,
        string $date,
        mixed $count,
        string $notes,
        mixed $kg = null,
        ?ProjectInvestmentPlan $investment = null,
        ?string $reason = null,
        ?string $foUnavailableReason = null,
        ?ProductionOperation $operation = null,
    ): ProjectProductionCycle {
        return $this->start($actor, $project, $unit, $input, $date, $count, $notes, $kg, $investment, null, $reason, $foUnavailableReason, $operation);
    }

    public function register(
        User $actor,
        Project $project,
        ProjectUnit $unit,
        string $date,
        mixed $count,
        string $notes,
        ProjectFundingSource $funding,
        ?ProjectInput $input = null,
        mixed $kg = null,
        ?ProjectInvestmentPlan $investment = null,
        ?ProductionOperation $operation = null,
    ): ProjectProductionCycle {
        return $this->start($actor, $project, $unit, $input, $date, $count, $notes, $kg, $investment, $funding, null, null, $operation);
    }

    private function start(
        User $actor,
        Project $project,
        ProjectUnit $unit,
        ?ProjectInput $input,
        string $date,
        mixed $count,
        string $notes,
        mixed $kg,
        ?ProjectInvestmentPlan $investment,
        ?ProjectFundingSource $registration,
        ?string $reason,
        ?string $foUnavailableReason,
        ?ProductionOperation $operation,
    ): ProjectProductionCycle {
        return DB::transaction(function () use ($actor, $project, $unit, $input, $date, $count, $notes, $kg, $investment, $registration, $reason, $foUnavailableReason, $operation) {
            $existing = $registration !== null;
            [$actor, $project] = $this->scoped($actor, $project, $existing ? 'registerExistingCycle' : 'recordStocking');
            $date = $this->date($date);
            $count = $this->count($count);
            $notes = $this->text($notes, 'stocking notes');
            $context = $existing ? ['recorded_by' => $actor->id] : $this->treasurer($actor, $project, $date, $reason, $foUnavailableReason);
            if ($previous = $operation?->previous($project, $actor)) {
                $this->status->ensure($actor, $project, 'history');

                return $project->cycles()->findOrFail($previous);
            }
            $this->status->ensure($actor, $project, $existing ? 'register_cycle' : 'stocking');
            $input = $input ? $this->input($project, $this->recordId($input)) : null;
            if (($input && $existing && $input->funding_source !== $registration) || (! $input && $kg !== null)) {
                throw new DomainRuleException('Check the linked input and funding.');
            }
            $unit = $this->ready($project, $unit, $date, $existing);
            $used = $input ? $this->allocation($project, $input, $date, $count, $kg) : null;
            $cycle = new ProjectProductionCycle;
            $cycle->forceFill($context + [
                'project_id' => $project->id, 'unit_id' => $unit->id, 'commodity_id' => $project->commodity_id, 'production_system' => $project->production_system,
                'funding_source' => $input?->funding_source ?? $registration, 'started_on' => $date, 'stocked_count' => $count, 'registered_existing' => $existing, 'registration_note' => $existing ? $notes : null,
                'cycle_number' => 1 + $project->cycles()
                    ->where('unit_id', $unit->id)->max('cycle_number'), 'status' => ProductionCycleStatus::Growing,
            ] + ($existing ? [] : UnitDimensions::snapshot($unit)) + $this->cycles->baseline($this->plan($project)->sharedLock()->first(), $date, $count))->save();
            $this->linkInvestment($cycle, $investment, $input);
            if ($input) {
                $stock = new ProjectStocking;
                $stock->forceFill($context + [
                    'project_id' => $project->id,
                    'cycle_id' => $cycle->id,
                    'input_id' => $input->id,
                    'stocked_on' => $date,
                    'stocked_count' => $count,
                    'quantity_used' => $used,
                    'notes' => $notes,
                ])->save();
                $this->audit->write($actor, $project,
                    'stocking_recorded', $stock, $date, $context['fallback_reason'] ?? null,
                    new: $stock->getAttributes());
            }
            $this->syncProject($actor, $project, $date, $notes);
            $this->audit->write($actor, $project,
                $existing ? 'existing_cycle_registered' : 'cycle_started', $cycle, $date, $context['fallback_reason'] ?? $notes,
                new: $cycle->getAttributes() + ['investment_id' => $investment?->getRawOriginal('id')] + ($operation?->metadata() ?? []));

            return $cycle;
        });
    }

    public function eligibleInputs(User $actor, Project $project): Paginator
    {
        return DB::transaction(function () use ($actor, $project) {
            [$actor, $project] = $this->scoped($actor, $project, 'recordStocking');
            $this->status->ensure($actor, $project, 'stocking');
            $received = ProjectInputReceipt::query()->whereColumn('input_id', 'project_inputs.id')
                ->effective()->selectRaw('coalesce(sum(quantity), 0)');
            $used = ProjectStocking::query()->whereColumn('input_id', 'project_inputs.id')
                ->whereNull('voided_at')->selectRaw('coalesce(sum(quantity_used), 0)');
            $balance = '('.$received->toSql().') - ('.$used->toSql().')';
            $bindings = [...$received->getBindings(), ...$used->getBindings()];

            return $this->compatibleInputs($project)->whereNull('voided_at')
                ->whereRaw("({$balance}) > 0", $bindings)->select(['id', 'item', 'unit', 'funding_source'])
                ->selectRaw("{$balance} as available", $bindings)->withCasts(['available' => 'decimal:3'])
                ->orderBy('id')->simplePaginate(25);
        });
    }

    public function readyUnits(User $actor, Project $project): Paginator
    {
        return DB::transaction(function () use ($actor, $project) {
            [$actor, $project] = $this->scoped($actor, $project, 'recordStocking');
            $this->status->ensure($actor, $project, 'stocking');

            return $this->availableUnits($project)->select('project_units.*')
                ->withCasts(['inspected_on' => 'date:Y-m-d'])->orderBy('label')->orderBy('id')
                ->addSelect(['closed_on' => $this->closures($project)->whereColumn('unit_id', 'project_units.id')->selectRaw('max(closed_on)')])
                ->simplePaginate(25)->through(fn ($unit) => $unit->only(['id', 'site_id', 'label', 'unit_type', 'closed_on']) + [
                    'inspected_on' => $unit->inspected_on->toDateString(), 'dimensions' => UnitDimensions::summary($unit),
                ]);
        });
    }

    public function availableUnits(Project $project): Builder
    {
        return $this->withFreshInspection($project->units()->getQuery())
            ->where('status', ProjectUnitStatus::Ready)
            ->where('inspected_on', '<=', now('Asia/Manila')->toDateString())
            ->whereHas('site', fn (Builder $site) => $site->whereNull('archived_at')->where('production_ready', true))
            ->whereNotExists(ProjectSiteDamage::query()->whereColumn('site_id', 'project_units.site_id')->whereNull('cleared_at'))
            ->whereDoesntHave('cycles', fn (Builder $cycle) => $cycle->where('status', ProductionCycleStatus::Growing));
    }

    private function compatibleInputs(Project $project): Builder
    {
        $seaweed = $this->seaweed($project);
        $units = $seaweed ? ['kg', 'pieces', 'pcs', 'points', 'planting points', 'propagules'] : ['pieces', 'pcs', 'fingerlings'];
        $incompatible = match (mb_strtolower($project->commodity->name)) {
            'seaweed' => ['fingerling', 'milkfish', 'tilapia'],
            'milkfish' => ['seaweed', 'propagule', 'seedling', 'tilapia'],
            'tilapia' => ['seaweed', 'propagule', 'seedling', 'milkfish'],
            default => ['seaweed', 'propagule', 'seedling'],
        };
        $inputs = ProjectInput::query()->where('project_id', $project->id)->where('category', ProjectInputCategory::StockingMaterial)
            ->whereIn(DB::raw('lower(unit)'), $units);
        foreach ($incompatible as $item) {
            $inputs->whereRaw('lower(item) not like ?', ['%'.$item.'%']);
        }

        return $inputs;
    }

    private function count(mixed $count): int
    {
        if ((! is_string($count) && ! is_int($count)) || filter_var($count, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new DomainRuleException('Enter a positive whole stocking count.');
        }

        return (int) $count;
    }

    private function input(Project $project, string $id): ProjectInput
    {
        return ProjectInput::query()
            ->where('project_id', $project->id)
            ->whereNull('voided_at')
            ->where('category', ProjectInputCategory::StockingMaterial->value)
            ->lockForUpdate()->find($id) ?? throw new DomainRuleException('Stocking input unavailable.');
    }

    private function closures(Project $project): Builder
    {
        $final = ProjectHarvest::query()->whereColumn('cycle_id', 'project_production_cycles.id')
            ->whereNull('voided_at')->where('kind', ProjectHarvestKind::Final)->selectRaw('max(harvest_date)');
        $cycles = $project->cycles()->where('status', '<>', ProductionCycleStatus::Voided)
            ->select('unit_id')->selectRaw('greatest(loss_closed_on, ('.$final->toSql().')) as closed_on', $final->getBindings());

        return ProjectProductionCycle::query()->fromSub($cycles->getQuery(), 'closures');
    }

    private function ready(Project $project, ProjectUnit $unit, string $date, bool $existing): ProjectUnit
    {
        $unit = $project->units()->lockForUpdate()->find($this->recordId($unit));
        if (! $unit || $unit->status !== ProjectUnitStatus::Ready || ! $unit->inspected_on || $unit->inspected_on->toDateString() > now('Asia/Manila')->toDateString()) {
            throw new DomainRuleException('Select a currently Ready unit with a completed inspection.');
        }
        if (! $existing && $unit->inspected_on->toDateString() > $date) {
            throw new DomainRuleException("Start on or after the Ready inspection on {$unit->inspected_on->toDateString()}.");
        }
        if (! $existing && (! $unit->dimensions_verified_at || ! in_array($unit->dimension_kind, UnitDimensions::methods($project->commodity->name, $project->production_system), true))) {
            throw new DomainRuleException('Ask the assigned Field Officer to verify Unit Dimensions at inspection before starting a new cycle.');
        }
        $site = $project->sites()->whereNull('archived_at')->find($unit->site_id);
        if (! $site || $this->openDamage($site)->exists()) {
            throw new DomainRuleException('The site is unavailable or damaged.');
        }
        if (! $site->production_ready) {
            throw new DomainRuleException('Ask the assigned Field Officer to mark this site Ready before starting or registering a cycle.');
        }
        if (! $this->withFreshInspection($project->units()->getQuery())->whereKey($unit->id)->exists()) {
            throw new DomainRuleException('A fresh unit inspection is required after site damage clearance.');
        }
        $cycles = $project->cycles()
            ->where('unit_id', $unit->id)
            ->where('status', '<>', ProductionCycleStatus::Voided->value)
            ->lockForUpdate()->get();
        if ($cycles->contains('status', ProductionCycleStatus::Growing)) {
            throw new DomainRuleException('This unit already has a Growing cycle. Select a free unit.');
        }
        $closed = $this->closures($project)->where('unit_id', $unit->id)->max('closed_on');
        if ($closed && $date < $closed) {
            throw new DomainRuleException("Start on or after the previous cycle closure on {$closed}.");
        }

        return $unit;
    }

    private function withFreshInspection(Builder $units): Builder
    {
        $cleared = ProjectSiteDamage::query()->whereColumn('site_id', 'project_units.site_id')->whereNotNull('cleared_at');
        $clearanceAfterInspection = ProjectAuditLog::query()->whereColumn('project_id', 'project_units.project_id')
            ->where('action', 'site_damage_cleared')->where('record_type', (new ProjectSiteDamage)->getTable())
            ->whereIn('record_id', (clone $cleared)->select('id'))
            ->whereColumn('effective_on', '>', 'project_units.inspected_on');
        $inspection = ProjectUnitInspection::query()->whereColumn('unit_id', 'project_units.id')
            ->whereColumn('inspected_on', 'project_units.inspected_on')->where('status', ProjectUnitStatus::Ready)
            ->whereRaw("project_unit_inspections.id::text = project_audit_logs.new_values->>'inspection_id'");
        $clearanceCount = (clone $cleared)->selectRaw('count(*)');
        $matchingAudit = ProjectAuditLog::query()->whereColumn('project_id', 'project_units.project_id')
            ->where('record_type', (new ProjectUnit)->getTable())->whereColumn('record_id', 'project_units.id')
            ->where('action', 'unit_inspected')->whereColumn('effective_on', 'project_units.inspected_on')
            ->whereRaw("new_values->>'site_id' = project_units.site_id::text")
            ->whereRaw("new_values->>'cleared_damage_count' = (".$clearanceCount->toSql().')::text', $clearanceCount->getBindings())
            ->whereExists($inspection);

        // An inspection on the clearance date must account for every clearance, including same-day damage.
        return $units->where(fn (Builder $eligible) => $eligible->whereNotExists($cleared)
            ->orWhere(fn (Builder $reinspected) => $reinspected
                ->whereNotExists((clone $cleared)->whereColumn('incident_on', '>', 'project_units.inspected_on'))
                ->whereNotExists($clearanceAfterInspection)->whereExists($matchingAudit)));
    }

    private function allocation(Project $project, ProjectInput $input, string $date, int $count, mixed $kg, ?string $exclude = null): string
    {
        $unit = mb_strtolower($input->unit);
        if (! $this->compatibleInputs($project)->whereKey($input->id)->exists()) {
            throw new DomainRuleException('The stocking material or measure does not match the commodity.');
        }
        $used = match (true) {
            $unit === 'kg' => $this->quantity($kg),
            $kg === null => $this->quantity($count),
            default => throw new DomainRuleException('Use a compatible stocking measure.'),
        };
        $this->ensureCoverage($input, $date, BigDecimal::of($used)->negated(), $exclude);

        return $used;
    }

    // A backdated allocation or purchase correction must leave every later stocking covered.
    public function ensureCoverage(ProjectInput $input, string $date, BigDecimal $change, ?string $exclude = null): void
    {
        $inventory = $this->inventory($input, $date, $exclude);
        if (BigDecimal::of($inventory['maximum'])->plus($change)->isNegative()) {
            $receipt = $inventory['first_receipt'];
            $hint = $receipt && $date < $receipt ? " First receipt: {$receipt}." : '';
            throw new DomainRuleException("Insufficient stock. Available on {$date}: {$inventory['on_date']} {$input->unit}. Maximum allocation: {$inventory['maximum']} {$input->unit} to cover transactions through {$inventory['limiting_date']}.{$hint}");
        }
    }

    private function inventory(ProjectInput $input, string $date, ?string $exclude = null): array
    {
        $receipts = ProjectInputReceipt::query()->where('input_id', $input->id)->effective()
            ->groupBy('received_on')->selectRaw('received_on, sum(quantity) as total')->get();
        $allocations = ProjectStocking::query()->where('input_id', $input->id)->whereNull('voided_at')
            ->when($exclude, fn ($query) => $query->whereKeyNot($exclude))
            ->groupBy('stocked_on')->selectRaw('stocked_on, sum(quantity_used) as total')->get();
        $changes = [$date => BigDecimal::zero()];
        $total = BigDecimal::zero();
        $first = null;
        foreach ($receipts as $receipt) {
            $key = $receipt->received_on->toDateString();
            $first = min($first ?? $key, $key);
            $total = $total->plus($receipt->total);
            $changes[$key] = BigDecimal::of($receipt->total);
        }
        foreach ($allocations as $entry) {
            $key = $entry->stocked_on->toDateString();
            $changes[$key] = ($changes[$key] ?? BigDecimal::zero())->minus($entry->total);
        }
        ksort($changes);
        $balance = BigDecimal::zero();
        foreach ($changes as $day => $delta) {
            $balance = $balance->plus($delta);
            if ($day < $date && $balance->isNegative()) {
                throw new DomainRuleException("Resolve the inventory deficit on {$day} before changing this allocation.");
            }
            if ($day === $date) {
                $maximum = $available = $balance;
                $limit = $day;
            } elseif ($day > $date && $balance->isLessThan($maximum)) {
                $maximum = $balance;
                $limit = $day;
            }
        }

        return ['received' => (string) $total->toScale(3), 'remaining' => (string) $balance->toScale(3),
            'on_date' => (string) $available->toScale(3), 'maximum' => (string) $maximum->toScale(3),
            'limiting_date' => $limit, 'first_receipt' => $first, 'unit' => $input->unit];
    }

    public function preview(User $actor, Project $project, array $data): array
    {
        return DB::transaction(function () use ($actor, $project, $data) {
            $existing = $data['mode'] === 'register';
            [$actor,$project] = $this->scoped($actor, $project, $existing ? 'registerExistingCycle' : 'recordStocking');
            $this->status->ensure($actor, $project, $existing ? 'register_cycle' : 'stocking');
            $date = $this->date($data['stocked_on']);
            $input = isset($data['input_id']) ? $this->compatibleInputs($project)->whereNull('voided_at')->findOrFail($data['input_id']) : null;
            $unit = $this->ready($project, $project->units()->findOrFail($data['unit_id']), $date, $existing);
            $count = isset($data['stocked_count']) ? $this->count($data['stocked_count']) : null;
            $kg = $input && mb_strtolower($input->unit) === 'kg' && isset($data['kg']) ? $this->quantity($data['kg']) : null;
            $inventory = $input ? $this->inventory($input, $date) : null;
            if ($input && mb_strtolower($input->unit) !== 'kg') {
                $inventory['maximum'] = (string) BigDecimal::of($inventory['maximum'])->toScale(0, RoundingMode::Floor)->toScale(3);
            }
            $amount = $input && mb_strtolower($input->unit) === 'kg' ? $kg : $count;

            return ['inventory' => $inventory, 'density' => $existing ? 'Unavailable' : UnitDimensions::density($unit, $count, $kg),
                'exceeds' => $inventory && $amount !== null && BigDecimal::of($amount)->isGreaterThan($inventory['maximum'])];
        });
    }

    private function linkInvestment(ProjectProductionCycle $cycle, ?ProjectInvestmentPlan $investment, ?ProjectInput $input): void
    {
        if (! $investment) {
            if ($cycle->funding_source === ProjectFundingSource::Association && (! $cycle->registered_existing
                || ProjectProductionCycle::query()->where('project_id', $cycle->project_id)->where('unit_id', $cycle->unit_id)->whereIn('status', [ProductionCycleStatus::Completed, ProductionCycleStatus::Lost])->exists())) {
                throw new DomainRuleException('Record a restocking investment first.');
            }

            return;
        }
        $plan = ProjectInvestmentPlan::query()
            ->where('project_id', $cycle->project_id)
            ->whereNull('cycle_id')
            ->where('planned_on', '<=', $cycle->started_on->toDateString())
            ->lockForUpdate()->find($this->recordId($investment));
        if (! $plan || $cycle->funding_source !== ProjectFundingSource::Association) {
            throw new DomainRuleException('Investment unavailable for this cycle.');
        }
        if ($plan->expense_id) {
            $expense = ProjectExpense::query()
                ->where('project_id', $cycle->project_id)
                ->whereNull('cycle_id')
                ->whereNotNull('input_id')
                ->where('input_id', ProjectExpense::query()->whereKey($plan->expense_id)->select('input_id'))
                ->where('input_id', $input?->id)
                ->whereIn('status', Finances::RESERVED)
                ->lockForUpdate()->first();
            if (! $expense) {
                throw new DomainRuleException('The investment expense is unavailable.');
            }

        }
        $plan->forceFill(['cycle_id' => $cycle->id])->save();
    }

    public function correct(
        User $actor,
        Project $project,
        ProjectProductionCycle $cycle,
        mixed $count,
        string $reason,
        mixed $kg = null,
        ?ProductionOperation $operation = null,
    ): void {
        DB::transaction(function () use ($actor, $project, $cycle, $count, $reason, $kg, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, 'correctEntry');
            if ($operation?->previous($project, $actor)) {
                $this->status->ensure($actor, $project, 'history');

                return;
            }
            $this->status->ensure($actor, $project, 'stocking');
            [$cycle, $stock, $input] = $this->editable($project, $cycle);
            $count = $this->count($count);
            $reason = $this->text($reason, 'correction reason');
            $old = $cycle->getAttributes() + ['quantity_used' => $stock?->quantity_used];
            if ($stock) {
                if (mb_strtolower($input->unit) === 'kg') {
                    $kg ??= $stock->quantity_used;
                }
                $used = $this->allocation($project, $input, $cycle->started_on->toDateString(), $count, $kg, $stock->id);
                $stock->forceFill(['stocked_count' => $count, 'quantity_used' => $used])->save();
            } elseif ($kg !== null) {
                throw new DomainRuleException('No weight-based allocation exists.');
            }
            $cycle->stocked_count = $count;
            $this->cycles->forecast($cycle);
            $cycle->save();
            $this->audit->write($actor, $project,
                'stocking_corrected', $cycle, now('Asia/Manila')->toDateString(), $reason,
                $old, $cycle->getAttributes() + ['quantity_used' => $stock?->quantity_used] + ($operation?->metadata() ?? []));
        });
    }

    private function editable(Project $project, ProjectProductionCycle $cycle): array
    {
        $id = $this->recordId($cycle);
        $query = ProjectStocking::query()->where('project_id', $project->id)->where('cycle_id', $id)->whereNull('voided_at');
        $inputId = $query->value('input_id');
        $input = $inputId ? $this->input($project, $inputId) : null;
        $project->units()->whereKey($project->cycles()->whereKey($id)->value('unit_id'))->lockForUpdate()->first();
        $cycle = $this->lockedCycle($project, $cycle);
        $stock = $query->lockForUpdate()->first();
        if ($this->correctionBlock($cycle, $stock)) {
            throw new DomainRuleException('Stocking is locked.');
        }

        return [$cycle, $stock, $input];
    }

    public function correctionBlock(ProjectProductionCycle $cycle, ?ProjectStocking $stock): ?string
    {
        return match (true) {
            $cycle->status !== ProductionCycleStatus::Growing => 'Only Growing cycles can be corrected or voided.',
            $cycle->harvests()->exists() => 'Stocking is locked because this cycle has a harvest record.',
            ! $stock && ! $cycle->registered_existing => 'This cycle has no active stocking allocation.',
            default => null,
        };
    }

    public function voidBlocked(ProjectProductionCycle $cycle): bool
    {
        return $cycle->adjusted_at !== null
            || $cycle->issues()->exists()
            || ProjectExpense::query()->where('cycle_id', $cycle->id)->exists()
            || ProjectInvestmentPlan::query()->where('cycle_id', $cycle->id)->exists();
    }

    public function void(User $actor, Project $project, ProjectProductionCycle $cycle, string $reason, ?ProductionOperation $operation = null): void
    {
        DB::transaction(function () use ($actor, $project, $cycle, $reason, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, 'correctEntry');
            if ($operation?->previous($project, $actor)) {
                $this->status->ensure($actor, $project, 'history');

                return;
            }
            $this->status->ensure($actor, $project, 'void_stocking');
            [$cycle, $stock] = $this->editable($project, $cycle);
            $reason = $this->text($reason, 'void reason');
            if ($this->voidBlocked($cycle)) {
                throw new DomainRuleException('The cycle has dependent records.');
            }
            $old = $cycle->getAttributes() + ['quantity_used' => $stock?->quantity_used];
            if ($stock) {
                $this->stamp($stock, 'voided_at');
                $stock->forceFill(['voided_by' => $actor->id, 'void_reason' => $reason])->save();
            }
            $cycle->forceFill(['status' => ProductionCycleStatus::Voided])->save();
            $today = now('Asia/Manila')->toDateString();
            $this->syncProject($actor, $project, $today, $reason);
            $this->audit->write($actor, $project,
                'stocking_voided', $cycle, $today, $reason,
                $old, $cycle->getAttributes() + ['stocking_id' => $stock?->id] + ($operation?->metadata() ?? []));
        });
    }

    private function syncProject(User $actor, Project $project, string $date, string $reason): void
    {
        $first = $project->cycles()->where('status', '<>', ProductionCycleStatus::Voided->value)->min('started_on');
        $installation = ProjectInstallation::query()->where('project_id', $project->id)->min('started_on');
        $old = $project->only(['implementation_status', 'actual_start_date']);
        $project->actual_start_date = $first && $installation ? min($first, $installation) : ($first ?? $installation);
        if ($project->workflow_status !== ProjectStatus::Suspended) {
            $project->workflow_status = $first ? ProjectStatus::Ongoing : ProjectStatus::NotStarted;
        }
        if ($project->isDirty()) {
            $project->updated_by = $actor->id;
            $project->save();
            $this->audit->write($actor, $project, 'project_stocking_status', $project, $date, $reason, $old, $project->only(array_keys($old)));
        }
    }
}
