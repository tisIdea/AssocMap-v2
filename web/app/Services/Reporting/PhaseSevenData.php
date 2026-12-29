<?php

namespace App\Services\Reporting;

use App\Models\ProjectExpense;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectHarvestUse;
use App\Models\ProjectInput;
use App\Models\ProjectIssue;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectVisit;
use App\Models\User;
use App\Services\Project\UnitDimensions;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LengthException;

final class PhaseSevenData
{
    public function records(User $actor, array $scope, array $filters): array
    {
        $projects = $scope['projects'];
        $ids = $projects->keys();
        $from = $filters['from'] ?? '0001-01-01';
        $to = $filters['to'] ?? '9999-12-31';
        $dates = [$from, $to];
        $cycles = ProjectProductionCycle::query()->whereIn('project_id', $ids)->where('status', '<>', 'voided');
        $harvests = ProjectHarvest::query()->whereIn('project_id', $ids)->effective();
        $rows = $this->rows((clone $harvests)->whereBetween('harvest_date', $dates)
            ->selectRaw('id,project_id,cycle_id,harvest_date as date,quantity,weight_basis,unit,kind')->toBase(), 'date');
        $units = $this->rows((clone $cycles)->where(fn ($q) => $q->whereBetween('started_on', $dates)
            ->orWhereBetween('loss_closed_on', $dates)->orWhereIn('id', $rows->pluck('cycle_id')))
            ->select(['id', 'project_id', 'cycle_number', 'started_on', 'status', 'loss_closed_on', 'registered_existing', 'stocked_count', 'production_system',
                'dimension_kind', 'length_m', 'width_m', 'depth_m', 'diameter_m', 'area_m2', 'line_count', 'line_length_m', 'total_length_m', 'dimensions_verified_at']), 'started_on')->keyBy('id');
        $harvest = $rows->map(function ($row) use ($units) {
            $cycle = $units->get($row->cycle_id);

            return (array) $row + ['cycle' => $cycle?->cycle_number, 'system' => $cycle?->production_system,
                'density' => $cycle?->dimensions_verified_at ? UnitDimensions::density($cycle, $cycle->stocked_count, (string) $row->quantity) : 'Unavailable'];
        });
        $production = $units->map(fn ($cycle) => [
            'project_id' => $cycle->project_id, 'date' => $cycle->getRawOriginal('started_on'), 'cycle' => $cycle->cycle_number,
            'origin' => $cycle->registered_existing ? 'Historical' : 'Recorded', 'state' => $cycle->status->value, 'loss' => $cycle->getRawOriginal('loss_closed_on'),
            'system' => $cycle->production_system, 'stocked' => $cycle->stocked_count,
            'dimensions' => $cycle->dimensions_verified_at ? UnitDimensions::summary($cycle) : 'Unavailable',
            'density' => $cycle->dimensions_verified_at ? UnitDimensions::density($cycle, $cycle->stocked_count) : 'Unavailable',
        ])->values();
        $visits = $this->rows(ProjectVisit::query()->visibleTo($actor)->whereIn('project_id', $ids)->whereBetween('visit_date', $dates)
            ->selectRaw('id,project_id,visit_date as date,follow_up_date as follow_up')->toBase(), 'date');
        $issues = $this->rows(ProjectIssue::query()->visibleTo($actor)->whereIn('project_id', $ids)
            ->where(fn ($q) => $q->whereBetween('incident_on', $dates)->orWhereBetween('resolved_on', $dates))
            ->selectRaw("id,project_id,incident_on as date,category,status as state,severity,resolved_on,loss_state,needs_reassessment,
                case when corrective_action is not null then 'Recorded' else 'Not recorded' end as corrective")->toBase(), 'date');
        $finance = $scope['canFinance'] ? $this->finance($actor, $ids, $dates, $harvests, $cycles) : collect();
        $delivery = $scope['canInventory'] ? $this->deliveries($actor, $ids, $dates) : collect();
        $history = $scope['staff'] ? $this->rows(DB::table('project_audit_logs')->whereIn('project_id', $ids)
            ->whereIn('action', ['project_suspend', 'project_resume', 'project_complete', 'project_reopen'])->whereBetween('effective_on', $dates)
            ->selectRaw("id,project_id,effective_on as date,action,old_values->>'status' as previous,new_values->>'status' as current_status"), 'date') : collect();

        return compact('production', 'harvest', 'finance', 'delivery', 'visits', 'issues', 'history');
    }

    private function finance(User $actor, Collection $ids, array $dates, $harvests, $cycles): Collection
    {
        // Filter the transaction date independently of the harvest and cycle dates.
        $effective = (clone $harvests)->select('id', 'project_id', 'weight_basis', 'unit');
        $sales = ProjectHarvestSale::query()->visibleTo($actor)->where('status', 'verified')->whereBetween('sale_date', $dates)
            ->joinSub(clone $effective, 'h', 'h.id', '=', 'harvest_id')
            ->selectRaw("project_harvest_sales.id, h.project_id,sale_date as date,'Sale' as kind,quantity_sold as quantity,h.unit,h.weight_basis,gross_revenue as revenue,null::numeric as expense")->toBase();
        $uses = ProjectHarvestUse::query()->visibleTo($actor)->where('status', 'verified')->whereBetween('used_on', $dates)
            ->joinSub(clone $effective, 'h', 'h.id', '=', 'harvest_id')
            ->selectRaw("project_harvest_uses.id,h.project_id,used_on,'Non-sale use',quantity_used,h.unit,h.weight_basis,null::numeric,null::numeric")->toBase();
        $expenses = ProjectExpense::query()->visibleTo($actor)->whereIn('project_id', $ids)->where('status', 'verified')
            ->whereBetween('incurred_on', $dates)->where(fn ($q) => $q->whereNull('cycle_id')->orWhereIn('cycle_id', (clone $cycles)->select('id')))
            ->selectRaw("id,project_id,incurred_on,'Expense',null::numeric,null,null,null::numeric,amount")->toBase();

        return $this->rows(DB::query()->fromSub($sales->unionAll($uses)->unionAll($expenses), 'verified'), 'date');
    }

    private function deliveries(User $actor, Collection $ids, array $dates): Collection
    {
        $inputs = ProjectInput::query()->visibleTo($actor)->whereIn('project_id', $ids)->whereNull('voided_at')
            ->where('funding_source', 'saad')->whereNotNull('approval_document_id');
        // The stored quantity already excludes held excess. A replacement supersedes its predecessor even across periods.
        $receipts = DB::table('project_input_receipts as r')->whereIn('input_id', (clone $inputs)->select('id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('project_input_receipts as next')->whereColumn('next.replaces_receipt_id', 'r.id'))
            ->where('received_on', '<=', $dates[1])->groupBy('input_id')
            ->selectRaw("input_id,sum(quantity) as received,sum(quantity) filter(where received_on>=?) as period_received,
                sum(excess_quantity) filter(where excess_status in ('pending','returned')) as held,
                sum(excess_quantity) filter(where excess_status in ('verified','direct')) as accepted_excess,
                max(received_on) as last_received_on", [$dates[0]]);
        $query = $inputs->leftJoinSub($receipts, 'r', 'r.input_id', '=', 'project_inputs.id')
            ->whereRaw("coalesce(recorded_on,(submitted_at at time zone 'Asia/Manila')::date)<=?", [$dates[1]])
            ->selectRaw('project_inputs.id,project_id,item,unit,approved_quantity as approved,coalesce(received,0) as received,
                coalesce(period_received,0) as period_received,coalesce(held,0) as held,coalesce(accepted_excess,0) as accepted_excess,last_received_on')->toBase();

        return $this->rows($query, 'item')->map(function ($row) {
            $row->remaining = $row->approved === null ? null : (string) BigDecimal::max('0.000', BigDecimal::of($row->approved)->minus($row->received));

            return $row;
        });
    }

    private function rows($query, string $order): Collection
    {
        $rows = $query->orderBy($order)->orderBy('id')->limit(5001)->get();
        if ($rows->count() > 5000) {
            throw new LengthException('More than 5,000 records match. Narrow the reporting period or select a project.');
        }

        return $rows;
    }
}
