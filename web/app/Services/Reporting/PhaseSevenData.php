<?php

namespace App\Services\Reporting;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Scoped source rows for a future Phase 7 reporting workflow. Not an HTTP endpoint. */
final class PhaseSevenData
{
    public function __construct(private readonly ReportingAccess $access) {}

    /**
     * Each query applies the authorized project scope in the database, before
     * records leave it. Callers must still validate dates, filters and exports.
     */
    public function records(?string $projectId = null, ?string $associationId = null): array
    {
        $projects = $this->access->projects($projectId, $associationId);
        $ids = static fn () => (clone $projects)->select('projects.id')->toBase();

        $cycles = DB::table('project_production_cycles')
            ->whereIn('project_production_cycles.project_id', $ids())
            ->where('project_production_cycles.status', '<>', 'voided');
        $cycleIds = static fn () => (clone $cycles)->select('project_production_cycles.id');

        $harvests = DB::table('project_harvests')
            ->whereIn('project_harvests.project_id', $ids())
            ->whereIn('project_harvests.cycle_id', $cycleIds())
            ->whereNull('project_harvests.voided_at');
        $harvestIds = static fn () => (clone $harvests)->select('project_harvests.id');

        $inputs = DB::table('project_inputs')
            ->whereIn('project_inputs.project_id', $ids())
            ->whereNull('project_inputs.voided_at');
        $inputIds = static fn () => (clone $inputs)->select('project_inputs.id');

        $receipts = DB::table('project_input_receipts as receipt')
            ->whereIn('receipt.input_id', $inputIds())
            ->where('receipt.quantity', '>', 0)
            ->whereNotExists(static function (Builder $query): void {
                $query->selectRaw('1')->from('project_input_receipts as replacement')
                    ->whereColumn('replacement.replaces_receipt_id', 'receipt.id');
            });

        return [
            'projects' => (clone $projects)->get(['projects.id', 'projects.association_id', 'projects.project_name', 'projects.commodity_id', 'projects.production_system', 'projects.implementation_status', 'projects.start_date', 'projects.actual_start_date', 'projects.closed_at'])->toArray(),
            'cycles' => $cycles->get(['id', 'project_id', 'commodity_id', 'production_system', 'funding_source', 'status', 'started_on', 'stocked_count', 'expected_kg', 'expected_harvest_on', 'yield_type'])->toArray(),
            'harvests' => $harvests->get(['id', 'project_id', 'cycle_id', 'harvest_date', 'quantity', 'unit', 'weight_basis', 'kind'])->toArray(),
            'inputs' => $inputs->get(['id', 'project_id', 'item', 'unit', 'approved_quantity', 'recorded_on'])->toArray(),
            'receipts' => $receipts->get(['receipt.id', 'receipt.input_id', 'receipt.received_on', 'receipt.quantity', 'receipt.replaces_receipt_id', 'receipt.excess_quantity', 'receipt.excess_status'])->toArray(),
            'sales' => DB::table('project_harvest_sales')->whereIn('harvest_id', $harvestIds())->where('status', 'verified')->get(['id', 'harvest_id', 'sale_date', 'quantity_sold', 'gross_revenue', 'reviewed_at'])->toArray(),
            'expenses' => DB::table('project_expenses')->whereIn('project_id', $ids())->where('status', 'verified')->where(static fn (Builder $query) => $query->whereNull('cycle_id')->orWhereIn('cycle_id', $cycleIds()))->get(['id', 'project_id', 'cycle_id', 'incurred_on', 'category', 'amount', 'reviewed_at'])->toArray(),
            'visits' => DB::table('project_visits')->whereIn('project_id', $ids())->get(['id', 'project_id', 'visit_date', 'observations', 'recommendations', 'follow_up_date'])->toArray(),
            'issues' => DB::table('project_issues')->whereIn('project_id', $ids())->get(['id', 'project_id', 'category', 'title', 'severity', 'status', 'submitted_at', 'resolved_on', 'resolved_at', 'corrective_action'])->toArray(),
        ];
    }
}
