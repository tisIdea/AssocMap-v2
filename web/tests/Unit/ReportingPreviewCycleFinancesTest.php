<?php

namespace Tests\Unit;

use App\Services\ReportingPreview\CycleFinances;
use App\Services\ReportingPreview\Fixture;
use PDO;
use PHPUnit\Framework\TestCase;

final class ReportingPreviewCycleFinancesTest extends TestCase
{
    public function test_only_association_funded_cycles_show_net_and_expenses_are_counted_once(): void
    {
        Fixture::seed();
        $db = Fixture::read();
        $rows = static fn (string $table) => $db->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);
        $sales = $rows('project_harvest_sales');
        $harvests = array_filter($rows('project_harvests'), fn ($harvest) => $harvest['voided_at'] === null);
        $expenses = $rows('project_expenses');
        $expenses[] = ['id' => Fixture::id(2001), 'project_id' => Fixture::id(101), 'cycle_id' => Fixture::id(601), 'status' => 'returned', 'amount' => 2000];
        $plans = $rows('project_investment_plans');
        $cycles = $rows('project_production_cycles');
        $projects = array_column($rows('projects'), null, 'id');
        $harvestMap = array_column($harvests, null, 'id');

        $finance = CycleFinances::rows($cycles, $projects, $sales, $harvestMap, $expenses, $plans);

        $this->assertSame([['project' => 'Bangus cage program', 'started' => '2026-01-10', 'gross' => '42000.00', 'expenses' => '7000.00', 'net' => '35000.00']], $finance);

        $expenses[0]['cycle_id'] = null;
        $this->assertSame($finance, CycleFinances::rows($cycles, $projects, $sales, $harvestMap, $expenses, $plans));
        $this->assertSame([], CycleFinances::rows($cycles, [], $sales, $harvestMap, $expenses, $plans));
    }
}
