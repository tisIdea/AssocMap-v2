<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\DB;

class ProductionCycleSummary
{
    public function __construct(
        private AssociationWorkflowAccess $access,
        private AssociationAccountAccess $accounts,
        private ProductionCycles $cycles,
        private ProjectStocking $stocking,
    ) {}

    public function workspace(User $user, Project $project): array
    {
        return DB::transaction(function () use ($user, $project): array {
            $actor = $this->access->lockActor($user, 'system_admin', 'field_officer', null);
            $project = $this->access->lockProject($project);
            $secretary = $actor->staff_role === null && $this->accounts->canActAs($actor, $project->association_id, 'secretary');
            $canReadHarvest = ! $secretary || $this->accounts->canActAs($actor, $project->association_id, 'treasurer');
            if ($canReadHarvest) {
                $this->cycles->requireRecorder($actor, $project);
            } else {
                $this->access->requireOfficer($actor, $project->association_id, 'secretary');
            }
            $canStock = ($actor->staff_role === 'field_officer' || $secretary) && $project->acceptsMonitoring();

            return [
                'project' => $project, 'role' => $actor->staff_role, 'canReadHarvest' => $canReadHarvest, 'canStock' => $canStock,
                'cycles' => $canReadHarvest ? $this->forProject($project) : new Paginator([], 0, 10),
                'stockingReceipts' => $canStock ? $this->stocking->options($project) : collect(),
                'stockingCycles' => $canStock ? $this->cycles->stockingCycleOptions($project) : collect(),
                'recentStocking' => $canStock ? $this->recentStocking($project) : collect(),
            ];
        }, 3);
    }

    private function recentStocking(Project $project): LengthAwarePaginator
    {
        return DB::table('project_stockings as stock')->join('project_deliveries as delivery', 'delivery.id', '=', 'stock.delivery_id')
            ->where('stock.project_id', $project->id)->orderByDesc('stock.stocked_on')->orderByDesc('stock.id')
            ->paginate(10, ['stock.stocked_on', 'stock.quantity', 'stock.cycle_id', 'delivery.item', 'delivery.unit'], 'stocking_page')->withQueryString();
    }

    private function forProject(Project $project): LengthAwarePaginator
    {
        $today = now('Asia/Manila')->toDateString();
        $cycles = DB::table('project_production_cycles')->where('project_id', $project->id)
            ->orderByDesc('started_on')->orderByDesc('id')->paginate(10, ['*'], 'cycles_page');
        $cycleIds = $cycles->getCollection()->pluck('id');
        $legacyStocking = DB::table('project_deliveries')->where('project_id', $project->id)->whereIn('cycle_id', $cycleIds)
            ->select('cycle_id', 'unit', 'quantity');
        $actualStocking = DB::table('project_stockings as stock')->join('project_deliveries as delivery', 'delivery.id', '=', 'stock.delivery_id')
            ->where('stock.project_id', $project->id)->whereIn('stock.cycle_id', $cycleIds)->select('stock.cycle_id', 'delivery.unit', 'stock.quantity');
        $stocked = DB::query()->fromSub($legacyStocking->unionAll($actualStocking), 'stocked_materials')
            ->selectRaw('cycle_id, unit, sum(quantity) as quantity')->groupBy('cycle_id', 'unit')
            ->orderBy('unit')->get()->groupBy('cycle_id');
        $harvests = $project->harvests()->whereIn('cycle_id', $cycleIds)
            ->withSum('sales as sold_kg', 'quantity_sold')->withSum('uses as used_kg', 'quantity_used')
            ->withSum('sales as gross_sales', 'gross_revenue')
            ->with(['sales' => fn ($sales) => $sales->orderBy('sale_date')->orderBy('id'), 'uses' => fn ($uses) => $uses->orderBy('used_on')->orderBy('id')])
            ->orderBy('harvest_date')->orderBy('id')->get()->groupBy('cycle_id');

        return $cycles->through(function ($cycle) use ($harvests, $stocked, $today) {
            $cycle->stocked = $stocked->get($cycle->id, collect())->map(fn ($batch) => [
                'unit' => $batch->unit, 'quantity' => (string) $this->decimal($batch->quantity),
            ]);
            $cycle->harvests = $harvests->get($cycle->id, collect());
            $totals = array_fill_keys(['quantity', 'sold_kg', 'used_kg', 'gross_sales'], BigDecimal::zero());
            foreach ($cycle->harvests as $harvest) {
                $harvest->timing = ProductionCycles::timing($cycle->window_starts_on, $cycle->window_ends_on, $harvest->harvest_date->toDateString());
                foreach ($totals as $field => $total) {
                    $totals[$field] = $total->plus($this->decimal($harvest->{$field}));
                }
                $harvest->remaining_kg = (string) $this->decimal($harvest->quantity)
                    ->minus($this->decimal($harvest->sold_kg))->minus($this->decimal($harvest->used_kg));
            }

            $cycle->target_display = $cycle->target_kg === null ? 'Target not set' : $this->decimal($cycle->target_kg).' kg';
            $cycle->totals = array_map(fn (BigDecimal $value) => (string) $value->toScale(2), $totals);
            $cycle->remaining_kg = (string) $totals['quantity']->minus($totals['sold_kg'])->minus($totals['used_kg'])->toScale(2);
            $cycle->timing = null;
            $cycle->harvest_status = $cycle->harvests->isEmpty() && $cycle->window_ends_on !== null && $today > $cycle->window_ends_on
                ? 'Harvest overdue' : null;

            return $cycle;
        })->withQueryString();
    }

    private function decimal(string|float|int|null $value): BigDecimal
    {
        return BigDecimal::of($value ?? 0)->toScale(2, RoundingMode::HalfUp);
    }
}
