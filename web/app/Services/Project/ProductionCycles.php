<?php

namespace App\Services\Project;

use App\Models\Commodity;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectProductionDefault;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProductionCycles
{
    use WorkflowContext;

    public function __construct(private ProjectStatusGuard $status, private AuditLogger $audit) {}

    public function defaults(User $actor, Project $project, ?string $survival, ?string $weight, mixed $days, ?ProductionOperation $operation = null): ProjectProductionDefault
    {
        return DB::transaction(function () use ($actor, $project, $survival, $weight, $days, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, 'correctEntry');
            if ($previous = $operation?->previous($project, $actor)) {
                $this->status->ensure($actor, $project, 'history');

                return $this->plan($project)->findOrFail($previous);
            }
            $this->status->ensure($actor, $project, 'stocking');
            Commodity::query()->lockForUpdate()->findOrFail($project->commodity_id);
            $plan = $this->plan($project)->lockForUpdate()->first() ?? new ProjectProductionDefault;
            $old = $plan->getAttributes();
            $plan->forceFill(['commodity_id' => $project->commodity_id, 'production_system' => $project->production_system] + $this->values($survival, $weight, $days))->save();
            $this->audit->write($actor, $project,
                'production_defaults', $plan, now('Asia/Manila')->toDateString(), old: $old,
                new: $plan->getAttributes() + ($operation?->metadata() ?? []));

            return $plan;
        });
    }

    public function currentDefaults(User $actor, Project $project): ?ProjectProductionDefault
    {
        return DB::transaction(function () use ($actor, $project) {
            [$actor, $project] = $this->scoped($actor, $project, 'correctEntry');
            $this->status->ensure($actor, $project, 'history');

            return $this->plan($project)->first();
        });
    }

    private function values(?string $survival, ?string $weight, mixed $days): array
    {
        foreach ([$survival, $weight] as $number) {
            if ($number !== null && (! preg_match('/\A\d{1,8}(?:\.\d{1,6})?\z/', $number) || ! BigDecimal::of($number)->isPositive())) {
                throw new DomainRuleException('Use positive plan values with up to six decimal places.');
            }
        }
        if (($survival !== null && BigDecimal::of($survival)->isGreaterThan(1))
            || ($days !== null && (! is_int($days) || $days < 1 || $days > 2147483647))) {
            throw new DomainRuleException('Check survival fraction and culture duration.');
        }

        return ['survival_fraction' => $survival, 'expected_kg_each' => $weight, 'culture_duration_days' => $days];
    }

    public function baseline(?ProjectProductionDefault $plan, string $date, int $count): array
    {
        $values = $this->values($plan?->survival_fraction, $plan?->expected_kg_each, $plan?->culture_duration_days);

        return $values + $this->estimate($date, $count, ...array_values($values));
    }

    public function estimate(string $date, int $count, ?string $survival, ?string $weight, ?int $days): array
    {
        $kg = $survival === null
            || $weight === null ? null : BigDecimal::of($count)->multipliedBy($survival)->multipliedBy($weight)->toScale(3, RoundingMode::HalfUp);
        $due = $days === null ? null : CarbonImmutable::parse($date, 'Asia/Manila')->addDays($days)->toDateString();
        if (($kg && $kg->isGreaterThan('9999999999999.999')) || ($due !== null && strlen($due) !== 10)) {
            throw new DomainRuleException('The forecast exceeds the supported range.');
        }

        return ['expected_kg' => $kg?->isPositive() ? (string) $kg : null, 'expected_harvest_on' => $due];
    }

    public function adjust(
        User $actor,
        Project $project,
        ProjectProductionCycle $cycle,
        string $reason,
        ?string $survival = null,
        ?string $weight = null,
        mixed $days = null,
        ?ProductionOperation $operation = null,
    ): void {
        DB::transaction(function () use ($actor, $project, $cycle, $reason, $survival, $weight, $days, $operation) {
            [$actor, $project] = $this->scoped($actor, $project, 'adjustCycle');
            if ($operation?->previous($project, $actor)) {
                $this->status->ensure($actor, $project, 'history');

                return;
            }
            $project->units()->whereKey($project->cycles()->whereKey($this->recordId($cycle))->value('unit_id'))->lockForUpdate()->first();
            $cycle = $this->lockedCycle($project, $cycle);
            $this->status->ensure($actor, $project, 'harvest_or_loss', $cycle);
            if ($cycle->status !== ProductionCycleStatus::Growing || ($survival === null && $weight === null && $days === null)) {
                throw new DomainRuleException('Adjust a growing cycle with at least one plan value.');
            }
            $old = $cycle->getAttributes();
            foreach (array_filter($this->values($survival, $weight, $days), fn ($v) => $v !== null) as $key => $value) {
                $cycle->{'adjusted_'.$key} = $value;
            }
            $this->forecast($cycle);
            $cycle->adjustment_reason = $this->text($reason, 'adjustment reason');
            $cycle->adjusted_by = $actor->id;
            $this->stamp($cycle, 'adjusted_at');
            $cycle->save();
            $this->audit->write($actor, $project,
                'cycle_adjusted', $cycle, now('Asia/Manila')->toDateString(), $cycle->adjustment_reason,
                $old, $cycle->getAttributes() + ($operation?->metadata() ?? []));
        });
    }

    public function forecast(ProjectProductionCycle $cycle): array
    {
        return $this->estimate($cycle->started_on->toDateString(), $cycle->stocked_count, $cycle->adjusted_survival_fraction ?? $cycle->survival_fraction, $cycle->adjusted_expected_kg_each ?? $cycle->expected_kg_each, $cycle->adjusted_culture_duration_days ?? $cycle->culture_duration_days);
    }

    // Set-based counterpart of forecast() for an authorized site, before pagination.
    public function siteDeadlines(string $today): Builder
    {
        $dates = DB::table('project_production_cycles as cycles')
            ->join('project_units as units', 'units.id', '=', 'cycles.unit_id')
            ->whereColumn('units.site_id', 'project_sites.id')
            ->whereColumn('cycles.project_id', 'projects.id')
            ->where('cycles.status', ProductionCycleStatus::Growing)
            ->selectRaw('cycles.started_on + coalesce(cycles.adjusted_culture_duration_days, cycles.culture_duration_days) as due');

        return DB::query()->fromSub($dates, 'forecast')
            ->selectRaw('bool_or(due = ?) as due_today, bool_or(due < ?) as overdue', [$today, $today]);
    }

    public function monitor(User $actor, Project $project, ProjectProductionCycle $cycle): array
    {
        return DB::transaction(function () use ($actor, $project, $cycle) {
            [$actor, $project] = $this->scoped($actor, $project, 'monitorProduction');
            $this->status->ensure($actor, $project, 'history');
            $cycle = $this->lockedCycle($project, $cycle);

            $allocation = in_array($cycle->dimension_kind, ['lines', 'measured_lines'], true)
                ? $cycle->stocking()->with('input:id,unit')->first() : null;
            $kg = mb_strtolower($allocation?->input?->unit ?? '') === 'kg' ? $allocation->quantity_used : null;

            return $this->monitoring($cycle) + ['dimensions' => UnitDimensions::summary($cycle),
                'density' => UnitDimensions::density($cycle, $cycle->stocked_count, $kg)];
        });
    }

    public function monitoring(ProjectProductionCycle $cycle): array
    {
        $forecast = $this->forecast($cycle);
        $today = CarbonImmutable::today('Asia/Manila');
        $days = $forecast['expected_harvest_on'] === null ? null : (int) $today->diffInDays(CarbonImmutable::parse($forecast['expected_harvest_on'], 'Asia/Manila'));
        $window = config('project-workflow.harvest_due_soon_days');

        return $forecast + ['estimate_flag' => $forecast['expected_kg'] === null ? 'No Estimate' : null, 'schedule' => match (true) {
            $cycle->status !== ProductionCycleStatus::Growing => null,
            $days === null => 'No Schedule',
            $days < 0 => 'Overdue',
            $days === 0 => 'Harvest Due Today',
            $window === null => null,
            $days <= $window => 'Harvest Due Soon',
            default => 'On Track',
        }];
    }
}
