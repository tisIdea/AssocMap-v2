<?php

namespace App\Services\Project;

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
use Illuminate\Support\Facades\DB;

final class Harvests
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit, private FallbackContext $fallback) {}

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
    ): ProjectHarvest {
        return DB::transaction(function () use ($actor, $project, $cycle, $kind, $date, $kg, $basis, $loss, $remarks, $reason, $foUnavailableReason) {
            [$actor, $project] = $this->scoped($actor, $project);
            $cycle = $this->lockedCycle($project, $cycle);
            $this->status->ensure($actor, $project, 'harvest_or_loss', $cycle);
            $context = $this->treasurer($actor, $project, $date, $reason, $foUnavailableReason);
            $history = $cycle->harvests()->whereNull('voided_at')->lockForUpdate()->get();
            if ($cycle->status !== ProductionCycleStatus::Growing || $history->contains('kind', ProjectHarvestKind::Final)) {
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
                    || ! $cycle->issues()->where('category', 'production_loss')->where('incident_on', '<=', $date)->whereKey($this->recordId($loss))->exists()) {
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
                new: $harvest->getAttributes() + ['cycle_status' => $cycle->status->value]);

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
    ): void {
        DB::transaction(function () use ($actor, $project, $cycle, $harvest, $date, $kg, $reason) {
            [$actor, $project] = $this->scoped($actor, $project, 'correctEntry');
            $cycle = $this->lockedCycle($project, $cycle);
            $this->status->ensure($actor, $project, 'harvest_or_loss', $cycle);
            $date = $this->date($date);
            $harvest = $cycle->harvests()->whereNull('voided_at')->lockForUpdate()->find($this->recordId($harvest));
            if (! $harvest
                || $harvest->loss_issue_id
                || $harvest->issues()->exists()
                || ProjectHarvestSale::query()->where('harvest_id', $harvest->id)->exists()
                || ProjectHarvestUse::query()->where('harvest_id', $harvest->id)->exists()
                || $project->cycles()->where('unit_id', $cycle->unit_id)->where('cycle_number', '>', $cycle->cycle_number)->where('status', '<>', ProductionCycleStatus::Voided->value)->exists()) {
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
                $old, $harvest->only(array_keys($old)));
        });
    }

    public function performance(User $actor, Project $project, ProjectProductionCycle $cycle): array
    {
        return DB::transaction(function () use ($actor, $project, $cycle) {
            [$actor, $project] = $this->scoped($actor, $project);
            $cycle = $this->lockedCycle($project, $cycle);
            $active = $cycle->harvests()->whereNull('voided_at');
            $total = BigDecimal::of((clone $active)->sum('quantity'))->toScale(3);
            $final = $active->where('kind', ProjectHarvestKind::Final)->first();
            $loss = $final && $total->isZero() && $cycle->loss_issue_id;
            $expected = $final && $cycle->expected_kg !== null && BigDecimal::of($cycle->expected_kg)->isPositive() ? BigDecimal::of($cycle->expected_kg) : null;
            $due = $cycle->expected_harvest_on;

            return ['total_kg' => (string) $total, 'completed_cycles' => $project->cycles()
                ->where('status', ProductionCycleStatus::Completed)->count(),
                'variance_kg' => $expected ? (string) $total->minus($expected) : null,
                'achievement_percent' => $expected ? (string) $total->multipliedBy(100)->dividedBy($expected, 2, RoundingMode::HalfUp) : null,
                'performance' => match (true) {
                    $loss => 'Total Production Loss',
                    ! $expected => null,
                    $total->isGreaterThan($expected) => 'Above Estimate',
                    $total->isLessThan($expected) => 'Below Estimate',
                    default => 'Met Estimate',
                },
                'timing' => ! $final || $loss || ! $due ? null : match ($final->harvest_date->toDateString() <=> $due->toDateString()) {
                    -1 => 'Early', 0 => 'On Time', 1 => 'Late',
                }];
        });
    }
}
