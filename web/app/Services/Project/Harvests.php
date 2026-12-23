<?php

namespace App\Services\Project;

use App\Models\AccountRole;
use App\Models\HarvestWeightBasis;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectHarvestUse;
use App\Models\ProjectIssue;
use App\Models\ProjectProductionCycle;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

final class Harvests
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit, private FallbackContext $fallback, private Finances $finances) {}

    public function record(
        User $actor,
        Project $project,
        ProjectProductionCycle $cycle,
        ProjectHarvestKind $kind,
        string $date,
        mixed $kg,
        ?HarvestWeightBasis $basis = null,
        ?ProjectIssue $loss = null,
        ?string $remarks = null,
        ?string $reason = null,
        ?string $foUnavailableReason = null,
        ?ProductionOperation $operation = null,
    ): ProjectHarvest {
        return DB::transaction(function () use ($actor, $project, $cycle, $kind, $date, $kg, $basis, $loss, $remarks, $reason, $foUnavailableReason, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, 'recordHarvest');
            $cycle = $this->lockHarvestCycle($project, $cycle);
            $context = $this->treasurer($actor, $project, $date, $reason, $foUnavailableReason);
            if ($previous = $operation?->previous($project, $actor)) {
                $this->status->ensure($actor, $project, 'history');

                return $cycle->harvests()->findOrFail($previous);
            }

            $this->status->ensure($actor, $project, 'harvest_or_loss', $cycle);
            if ($cycle->status !== ProductionCycleStatus::Growing) {
                throw new DomainRuleException('The cycle is closed.');
            }
            $history = $cycle->harvests()->whereNull('voided_at')->lockForUpdate()->get();
            if ($history->contains('kind', ProjectHarvestKind::Final)) {
                throw new DomainRuleException('The cycle is closed.');
            }
            if ($date < $cycle->started_on->toDateString()
                || ($kind === ProjectHarvestKind::Final && $history->contains(fn ($h) => $h->harvest_date->toDateString() > $date))) {
                throw new DomainRuleException('Check the stocking and partial harvest dates.');
            }
            if ($this->seaweed($project) !== ($basis !== null) || $history->contains(fn ($h) => $h->weight_basis !== $basis)) {
                throw new DomainRuleException('Use the same seaweed weight basis throughout the cycle.');
            }
            $kg = $this->quantity($kg, true);
            if ($kg === '0.000') {
                if (! $loss
                    || $kind !== ProjectHarvestKind::Final
                    || ! $cycle->issues()->where('project_id', $project->id)->where('category', 'production_loss')
                        ->whereBetween('incident_on', [$cycle->started_on->toDateString(), $date])
                        ->sharedLock()->find($this->recordId($loss))) {
                    throw new DomainRuleException('Zero yield requires a final harvest with a documented loss for this cycle.');
                }
                if ($history->isEmpty()) {
                    $cycle->forceFill(['status' => ProductionCycleStatus::Lost, 'loss_issue_id' => $this->recordId($loss)])->save();
                } else {
                    $cycle->forceFill(['status' => ProductionCycleStatus::Completed])->save();
                }
            } elseif ($loss) {
                throw new DomainRuleException('Only a zero final can carry a loss issue.');
            } elseif ($kind === ProjectHarvestKind::Final) {
                $cycle->forceFill(['status' => ProductionCycleStatus::Completed])->save();
            }
            $harvest = new ProjectHarvest;
            $harvest->forceFill($context + [
                'project_id' => $project->id,
                'cycle_id' => $cycle->id,
                'kind' => $kind,
                'harvest_date' => $date,
                'quantity' => $kg,
                'unit' => 'kg',
                'weight_basis' => $basis,
                'loss_issue_id' => $loss ? $this->recordId($loss) : null,
                'remarks' => $remarks === null ? null : $this->text($remarks, 'remarks'),
            ])->save();
            $this->audit->write($actor, $project,
                'harvest_recorded', $harvest, $date, $context['fallback_reason'],
                new: $harvest->getAttributes() + ['cycle_status' => $cycle->status->value] + ($operation?->metadata() ?? []));

            return $harvest;
        });
    }

    public function correct(
        User $actor,
        Project $project,
        ProjectProductionCycle $cycle,
        ProjectHarvest $harvest,
        string $date,
        mixed $kg,
        string $reason,
        ?ProductionOperation $operation = null,
    ): void {
        DB::transaction(function () use ($actor, $project, $cycle, $harvest, $date, $kg, $reason, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, 'correctEntry');
            $cycle = $this->lockHarvestCycle($project, $cycle);
            $harvestId = $this->recordId($harvest);
            if ($operation?->previous($project, $actor) === $harvestId) {
                $this->status->ensure($actor, $project, 'history');
                $cycle->harvests()->findOrFail($harvestId);

                return;
            }

            $this->status->ensure($actor, $project, 'harvest_or_loss', $cycle);
            $date = $this->date($date);
            $harvest = $cycle->harvests()->whereNull('voided_at')->lockForUpdate()->find($harvestId);
            if (! $harvest || $this->correctionBlock($project, $cycle, $harvest)) {
                throw new DomainRuleException('Harvest unavailable or locked by dependent records.');
            }
            $final = $harvest->kind === ProjectHarvestKind::Final;
            if ($date < $cycle->started_on->toDateString()
                || $cycle->harvests()->whereNull('voided_at')->where('kind', $final ? ProjectHarvestKind::Partial : ProjectHarvestKind::Final)->where('harvest_date', $final ? '>' : '<', $date)->exists()) {
                throw new DomainRuleException('Invalid harvest chronology.');
            }
            $old = $harvest->only(['harvest_date', 'quantity']);
            $harvest->forceFill(['harvest_date' => $date, 'quantity' => $this->quantity($kg)])->save();
            $this->audit->write($actor, $project,
                'harvest_corrected', $harvest, $date, $this->text($reason, 'correction reason'),
                $old, $harvest->only(array_keys($old)) + ($operation?->metadata() ?? []));
        });
    }

    private function correctionBlock(Project $project, ProjectProductionCycle $cycle, ProjectHarvest $harvest): ?string
    {
        return match (true) {
            ! $this->status->allowsHarvestOperation($project, $cycle) => 'Corrections are unavailable at the current project status.',
            $harvest->voided_at !== null => 'This harvest was voided.',
            $harvest->loss_issue_id !== null => 'This harvest is linked to documented production loss.',
            $harvest->issues()->exists() => 'An issue is linked to this harvest.',
            ProjectHarvestSale::query()->where('harvest_id', $harvest->id)->exists() => 'Sales are linked to this harvest.',
            ProjectHarvestUse::query()->where('harvest_id', $harvest->id)->exists() => 'Stock uses are linked to this harvest.',
            $project->cycles()->where('unit_id', $cycle->unit_id)->where('cycle_number', '>', $cycle->cycle_number)
                ->where('status', '<>', ProductionCycleStatus::Voided)->exists() => 'A later production cycle is recorded on this unit.',
            default => null,
        };
    }

    public function history(User $actor, Project $project, ProjectProductionCycle $cycle, ?ProjectHarvest $harvest = null, bool $workspace = false): Paginator|ProjectHarvest
    {
        return DB::transaction(function () use ($actor, $project, $cycle, $harvest, $workspace) {
            [$actor, $project] = $this->scoped($actor, $project, 'recordHarvest');
            $this->status->ensure($actor, $project, 'history');
            $cycle = $this->lockedCycle($project, $cycle);
            $fields = ['id', 'kind', 'harvest_date', 'quantity', 'unit', 'weight_basis', 'loss_issue_id', 'voided_at'];
            $query = $cycle->harvests()->withCasts(['harvest_date' => 'date:Y-m-d']);
            if ($harvest === null) {
                return $query->orderByDesc('harvest_date')->orderByDesc('id')->simplePaginate(25, $fields);
            }

            $fields = [...$fields, 'remarks', 'submitted_at'];
            if ($actor->recognizedRole() === AccountRole::Admin) {
                $fields = [...$fields, 'recorded_by', 'covered_role', 'fallback_reason', 'voided_by', 'void_reason'];
            }

            $record = $query->findOrFail($this->recordId($harvest), $fields);
            if ($workspace) {
                $record->setAttribute('finance', $this->finances->harvestAllocation($actor, $project, $record));
            }
            if ($workspace && $actor->recognizedRole() === AccountRole::Admin) {
                $record->load('recordedBy:id,first_name,last_name', 'voidedBy:id,first_name,last_name');
                $record->setAttribute('recorder_name', $record->recordedBy ? trim($record->recordedBy->first_name.' '.$record->recordedBy->last_name) : null);
                $record->setAttribute('voided_by_name', $record->voidedBy ? trim($record->voidedBy->first_name.' '.$record->voidedBy->last_name) : null);
                $record->unsetRelation('recordedBy')->unsetRelation('voidedBy');
                $record->setAttribute('correction_block', $this->correctionBlock($project, $cycle, $record));
            }

            return $record;
        });
    }

    public function documentedLoss(User $actor, Project $project, ProjectProductionCycle $cycle, bool $workspace = false): ?ProjectIssue
    {
        return DB::transaction(function () use ($actor, $project, $cycle, $workspace) {
            [$actor, $project] = $this->scoped($actor, $project, 'recordHarvest');
            $this->status->ensure($actor, $project, 'history');

            return $this->lockedCycle($project, $cycle)->issues()->where('category', 'production_loss')
                ->withCasts(['incident_on' => 'date:Y-m-d'])->first($workspace ? ['id', 'incident_on', 'title'] : ['id', 'incident_on']);
        });
    }

    public function performance(User $actor, Project $project, ProjectProductionCycle $cycle, bool $workspace = false): array
    {
        return DB::transaction(function () use ($actor, $project, $cycle, $workspace) {
            [$actor, $project] = $this->scoped($actor, $project);
            $this->status->ensure($actor, $project, 'history');
            $cycle = $this->lockedCycle($project, $cycle);
            $active = $cycle->harvests()->whereNull('voided_at');
            $total = BigDecimal::of((clone $active)->sum('quantity'))->toScale(3);
            $final = (clone $active)->where('kind', ProjectHarvestKind::Final)->first();
            $data = $this->comparison($cycle, (string) $total, $final?->harvest_date->toDateString()) + [
                'weight_basis' => ($final ?? (clone $active)->where('kind', ProjectHarvestKind::Partial)->first())?->weight_basis?->value,
                'completed_cycles' => $project->cycles()
                    ->where('status', ProductionCycleStatus::Completed)->count(),
            ];

            if ($workspace) {
                $partials = (clone $active)->where('kind', ProjectHarvestKind::Partial);
                $data['partial_count'] = $partials->count();
                $data['baseline_kg'] = $cycle->expected_kg;
                if ($actor->can('recordHarvest', $project)) {
                    $data['latest_partial_on'] = $partials->max('harvest_date');
                }
            }

            return $data;
        });
    }

    public function comparison(ProjectProductionCycle $cycle, string $quantity, ?string $finalDate): array
    {
        $total = BigDecimal::of($quantity)->toScale(3);
        $loss = $finalDate && $total->isZero() && $cycle->loss_issue_id;
        $expected = $finalDate && $cycle->expected_kg !== null && BigDecimal::of($cycle->expected_kg)->isPositive() ? BigDecimal::of($cycle->expected_kg) : null;
        $due = $cycle->expected_harvest_on?->toDateString();

        return [
            'total_kg' => (string) $total, 'status' => $cycle->status->value,
            'final_harvest_date' => $finalDate, 'expected_kg' => $expected === null ? null : (string) $expected,
            'expected_harvest_on' => $due,
            'variance_kg' => $expected ? (string) $total->minus($expected) : null,
            'achievement_percent' => $expected ? (string) $total->multipliedBy(100)->dividedBy($expected, 2, RoundingMode::HalfUp) : null,
            'performance' => match (true) {
                $loss => 'Total Production Loss',
                ! $expected => null,
                $total->isGreaterThan($expected) => 'Above Estimate',
                $total->isLessThan($expected) => 'Below Estimate',
                default => 'Met Estimate',
            },
            'timing' => ! $finalDate || $loss || ! $due ? null : match ($finalDate <=> $due) {
                -1 => 'Early', 0 => 'On Time', 1 => 'Late',
            },
        ];
    }

    private function lockHarvestCycle(Project $project, ProjectProductionCycle $cycle): ProjectProductionCycle
    {
        $unitId = $project->cycles()->whereKey($this->recordId($cycle))->value('unit_id');
        $project->units()->whereKey($unitId)->lockForUpdate()->first()
            ?? throw new DomainRuleException('Cycle unavailable.');

        return $this->lockedCycle($project, $cycle);
    }
}
