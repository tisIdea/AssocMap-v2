<?php

namespace App\Services;

use App\Models\FinanceEntryType;
use App\Models\FinanceVerificationStatus;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectProductionCycle;
use App\Models\User;
use App\Services\Project\Finances;
use App\Services\Project\ProductionCycles as CycleForecasts;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class ProductionCycleSummary
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private CycleForecasts $forecasts,
    ) {}

    public function workspace(User $user, Project $project): array
    {
        return DB::transaction(function () use ($user, $project): array {
            $actor = $this->access->lockActor($user, 'system_admin', 'field_officer', null);
            $project = $this->access->lockProject($project);
            abort_unless($actor->can('view', $project), 404);

            return [
                'project' => $project, 'role' => $actor->staff_role, 'canReadHarvest' => true, 'canStock' => false,
                'cycles' => $this->forProject($project),
            ];
        }, 3);
    }

    private function forProject(Project $project): LengthAwarePaginator
    {
        $cycles = $project->cycles()->where('status', '<>', ProductionCycleStatus::Voided)
            ->with(['harvests' => function ($harvests) use ($project): void {
                $harvests->select(['id', 'cycle_id', 'harvest_date', 'quantity', 'kind', 'weight_basis', 'remarks'])
                    ->where('project_id', $project->id)->whereNull('voided_at')->orderBy('harvest_date')->orderBy('id');
            }])->orderByDesc('started_on')->orderByDesc('id')->paginate(10, [
                'id', 'started_on', 'status', 'loss_closed_on', 'funding_source', 'stocked_count', 'expected_kg', 'expected_harvest_on',
                'survival_fraction', 'expected_kg_each', 'culture_duration_days', 'adjusted_survival_fraction',
                'adjusted_expected_kg_each', 'adjusted_culture_duration_days',
            ], 'cycles_page');

        $this->loadAllocations($project, $cycles->getCollection()->flatMap->harvests);

        return $cycles->through($this->present(...))->withQueryString();
    }

    private function loadAllocations(Project $project, Collection $harvests): void
    {
        if ($harvests->isEmpty()) {
            return;
        }

        // The normal sales and uses relationships are scoped to recording duties.
        $ids = $harvests->pluck('id');
        $sales = FinanceEntryType::Sales->records($project)->whereIn('harvest_id', $ids)
            ->whereIn('status', Finances::SALE_RESERVATIONS)->orderBy('sale_date')->orderBy('id')
            ->get(['id', 'harvest_id', 'sale_date', 'quantity_sold', 'unit_price', 'gross_revenue', 'status'])->groupBy('harvest_id');
        $uses = FinanceEntryType::Uses->records($project)->whereIn('harvest_id', $ids)
            ->whereIn('status', Finances::RESERVED)->orderBy('used_on')->orderBy('id')
            ->get(['id', 'harvest_id', 'used_on', 'quantity_used', 'purpose', 'status'])->groupBy('harvest_id');

        foreach ($harvests as $harvest) {
            $reservedSales = $sales->get($harvest->id, collect());
            $reservedUses = $uses->get($harvest->id, collect());
            $verifiedSales = $reservedSales->whereStrict('status', FinanceVerificationStatus::Verified)->values();
            $verifiedUses = $reservedUses->whereStrict('status', FinanceVerificationStatus::Verified)->values();
            $harvest->setRelation('sales', $verifiedSales);
            $harvest->setRelation('uses', $verifiedUses);
            $harvest->sold_kg = $this->sum($verifiedSales, 'quantity_sold');
            $harvest->used_kg = $this->sum($verifiedUses, 'quantity_used');
            $harvest->gross_sales = $this->sum($verifiedSales, 'gross_revenue');
            $harvest->reserved_sales = $this->sum($reservedSales, 'quantity_sold');
            $harvest->reserved_uses = $this->sum($reservedUses, 'quantity_used');
        }
    }

    private function sum(Collection $entries, string $field): ?string
    {
        return $entries->isEmpty() ? null : (string) BigDecimal::sum(...$entries->pluck($field)->all());
    }

    private function present(ProjectProductionCycle $cycle): stdClass
    {
        $forecast = $this->forecasts->monitoring($cycle);
        $due = $cycle->expected_harvest_on?->toDateString();
        $totals = array_fill_keys(['quantity', 'sold_kg', 'used_kg', 'gross_sales'], BigDecimal::zero());
        $remaining = BigDecimal::zero();

        foreach ($cycle->harvests as $harvest) {
            $harvest->timing = $this->harvestTiming($cycle, $harvest, $due);
            foreach ($totals as $field => $total) {
                $totals[$field] = $total->plus($harvest->{$field} ?? 0);
            }
            $available = BigDecimal::of($harvest->quantity)->minus($harvest->reserved_sales ?? 0)->minus($harvest->reserved_uses ?? 0);
            $harvest->remaining_kg = $this->display($available);
            $harvest->makeHidden(['reserved_sales', 'reserved_uses']);
            $remaining = $remaining->plus($available);
        }

        return (object) [
            'id' => $cycle->id, 'started_on' => $cycle->started_on->toDateString(), 'status' => $cycle->status->value,
            'window_starts_on' => $forecast['expected_harvest_on'], 'window_ends_on' => $forecast['expected_harvest_on'],
            'target_kg' => $forecast['expected_kg'],
            'target_display' => $forecast['expected_kg'] === null ? 'Target not set' : $forecast['expected_kg'].' kg',
            'stocked' => collect([['quantity' => $this->display(BigDecimal::of($cycle->stocked_count)), 'unit' => 'stock count']]),
            'harvests' => $cycle->harvests, 'totals' => array_map($this->display(...), $totals),
            'remaining_kg' => $this->display($remaining), 'timing' => null,
            'harvest_status' => $cycle->status === ProductionCycleStatus::Lost ? 'Total Production Loss' : ($cycle->loss_closed_on ? 'Confirmed remaining loss' : $forecast['schedule']),
            'income_status' => $totals['gross_sales']->isPositive() ? 'Income Generating'
                : ($totals['quantity']->isPositive() ? 'Harvest Without Sales' : null),
        ];
    }

    private function harvestTiming(ProjectProductionCycle $cycle, ProjectHarvest $harvest, ?string $due): ?string
    {
        if ($due === null || $harvest->kind !== ProjectHarvestKind::Final || $cycle->status === ProductionCycleStatus::Lost) {
            return null;
        }

        return match ($harvest->harvest_date->toDateString() <=> $due) {
            -1 => 'Early',
            0 => 'On Time',
            1 => 'Late',
        };
    }

    private function display(BigDecimal $value): string
    {
        return (string) $value->toScale(2, RoundingMode::HalfUp);
    }
}
