<?php

namespace App\Services\ReportingPreview;

use Brick\Math\BigDecimal;

final class CycleFinances
{
    /**
     * The caller supplies scoped cycles and period-filtered, effective financial records.
     */
    public static function rows(array $cycles, array $projectMap, array $sales, array $harvestMap, array $expenses, array $plans): array
    {
        $rows = [];
        foreach ($cycles as $cycle) {
            $projectId = $cycle['project_id'];
            $cycleId = $cycle['id'];
            if ($cycle['funding_source'] !== 'association' || $cycle['status'] === 'voided' || ! isset($projectMap[$projectId])) {
                continue;
            }

            $linked = array_column(array_filter($plans, fn ($plan) => $plan['project_id'] === $projectId && $plan['cycle_id'] === $cycleId), 'expense_id');
            $cycleSales = array_filter($sales, fn ($sale) => $sale['status'] === 'verified'
                && ($harvestMap[$sale['harvest_id']]['cycle_id'] ?? null) === $cycleId);
            $cycleExpenses = array_filter($expenses, fn ($expense) => $expense['status'] === 'verified'
                && $expense['project_id'] === $projectId
                && ($expense['cycle_id'] === $cycleId || in_array($expense['id'], $linked, true)));
            if ($cycleSales === [] && $cycleExpenses === []) {
                continue;
            }

            $gross = self::sum($cycleSales, 'gross_revenue');
            $cost = self::sum($cycleExpenses, 'amount');
            $rows[] = [
                'project' => $projectMap[$projectId]['project_name'],
                'started' => $cycle['started_on'],
                'gross' => (string) $gross,
                'expenses' => (string) $cost,
                'net' => (string) $gross->minus($cost),
            ];
        }

        return $rows;
    }

    private static function sum(array $rows, string $column): BigDecimal
    {
        return array_reduce($rows, fn (BigDecimal $total, array $row) => $total->plus((string) $row[$column]), BigDecimal::zero())->toScale(2);
    }
}
