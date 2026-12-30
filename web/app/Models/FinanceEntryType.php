<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

enum FinanceEntryType: string
{
    case Sales = 'sales';
    case Uses = 'uses';
    case Expenses = 'expenses';
    case Investments = 'investments';

    public function records(Project $project): Builder
    {
        return match ($this) {
            self::Sales => ProjectHarvestSale::query()->whereIn('harvest_id', $project->harvests()->select('id')),
            self::Uses => ProjectHarvestUse::query()->whereIn('harvest_id', $project->harvests()->select('id')),
            self::Expenses => ProjectExpense::query()->where('project_id', $project->id),
            self::Investments => ProjectInvestmentPlan::query()->where('project_id', $project->id),
        };
    }

    public function fields(bool $detail, bool $includePrivate = false): array
    {
        $fields = match ($this) {
            self::Sales => ['harvest_id', 'sale_date', 'quantity_sold', 'unit_price', 'gross_revenue', ...($detail && $includePrivate ? ['buyer', 'evidence_key'] : [])],
            self::Uses => ['harvest_id', 'used_on', 'quantity_used', 'purpose'],
            self::Expenses => ['input_id', 'cycle_id', 'incurred_on', 'category', 'amount'],
            self::Investments => ['cycle_id', 'expense_id', 'planned_on', 'source', 'amount'],
        };
        if ($this !== self::Investments) {
            $fields = [...$fields, 'status', 'reviewed_at', 'acceptance_method', 'entry_version'];
            if ($detail) {
                $fields[] = 'reviewed_by';
                if ($includePrivate) {
                    $fields[] = 'review_reason';
                }
            }
        }

        return ['id', 'submitted_at', ...$fields, ...($detail ? ['recorded_by', 'covered_role'] : []),
            ...($detail && $includePrivate ? ['fallback_reason'] : [])];
    }
}
