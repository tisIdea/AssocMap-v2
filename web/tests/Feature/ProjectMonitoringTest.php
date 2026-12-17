<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectHarvest;
use App\Models\User;
use App\Support\UuidRecord;
use Database\Seeders\CebuBarangaySeeder;
use Database\Seeders\CebuGeographySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\RefreshAssocMapDatabase;
use Tests\Support\UuidFixtures;
use Tests\TestCase;

class ProjectMonitoringTest extends TestCase
{
    use RefreshAssocMapDatabase;

    private User $admin;

    private User $officer;

    private string $projectId;

    private string $associationId;

    private string $assignmentId;

    private string $cycleId;

    private string $today;

    private string $yesterday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $this->admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->officer = User::factory()->create(['staff_role' => 'field_officer']);
        $this->today = now('Asia/Manila')->toDateString();
        $this->yesterday = now('Asia/Manila')->subDay()->toDateString();
        $this->associationId = UuidRecord::insert(DB::table('associations'), [
            'name' => 'Coastal Growers', 'barangay_id' => DB::table('barangays')->orderBy('id')->value('id'),
            'coverage_from' => $this->yesterday, 'created_by' => $this->admin->id,
        ]);
        $this->assignmentId = $this->assign($this->officer, $this->yesterday);
        $commodity = DB::table('commodities')->insertGetId(['name' => 'Milkfish']);
        $this->projectId = UuidRecord::insert(DB::table('projects'), [
            'association_id' => $this->associationId, 'project_code' => 'AQ-001', 'project_name' => 'Cage culture',
            'commodity_id' => $commodity, 'expected_production' => '15.00', 'production_unit' => 'kg',
            'expected_income' => '20.00', 'created_by' => $this->admin->id,
        ]);
        $delivery = UuidRecord::insert(DB::table('project_deliveries'), [
            'project_id' => $this->projectId, 'recorded_by' => $this->officer->id, 'delivered_on' => $this->yesterday,
            'item' => 'Fingerlings', 'stock_type' => 'fingerlings', 'quantity' => '100', 'unit' => 'pieces',
        ]);
        $this->cycleId = UuidRecord::insert(DB::table('project_production_cycles'), [
            'project_id' => $this->projectId, 'delivery_id' => $delivery, 'started_on' => $this->yesterday,
        ]);
    }

    public function test_partial_sales_calculate_revenue_and_cannot_exceed_the_harvest(): void
    {
        $this->actingAs($this->admin, 'web');
        $harvest = $this->recordHarvest();
        $this->assertSame('Milkfish', ProjectHarvest::query()->findOrFail($harvest)->project->commodity->name);
        $url = route('admin.projects.harvests.sales.store', [$this->projectId, $harvest]);

        $this->postJson($url, $this->sale('3.25', '2.99') + ['recorded_by' => $this->officer->id, 'gross_revenue' => 1, 'unit' => 'pieces'])
            ->assertCreated()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('recorded_by', $this->admin->id)->assertJsonPath('harvest_id', $harvest)
            ->assertJsonPath('quantity_sold', '3.25')->assertJsonPath('gross_revenue', '9.72');
        $this->postJson($url, $this->sale('6.76', '1.11'))->assertUnprocessable()->assertJsonValidationErrors('quantity_sold');
        $this->postJson($url, $this->sale('6.75', '1.11'))->assertCreated()->assertJsonPath('gross_revenue', '7.49');
        $this->postJson($url, $this->sale('0.01', '2.00'))->assertUnprocessable()->assertJsonValidationErrors('quantity_sold');
        $this->assertDatabaseCount('project_harvest_sales', 2);

        $this->get(route('admin.projects.show', $this->projectId))->assertOk()
            ->assertSee('15.00 kg')->assertSee('10.00 kg')->assertSee('17.21');
    }

    public function test_harvest_and_sale_routes_reject_invalid_values_and_wrong_project(): void
    {
        $harvestUrl = route('admin.projects.harvests.store', $this->projectId);
        $this->postJson($harvestUrl)->assertUnauthorized();
        $this->actingAs($this->officer, 'web')->postJson($harvestUrl)->assertForbidden();
        $this->actingAs($this->admin, 'web')->postJson($harvestUrl, [
            'harvest_date' => now('Asia/Manila')->addDay()->toDateString(), 'quantity' => '0', 'unit' => ' ',
        ])->assertUnprocessable()->assertJsonValidationErrors(['harvest_date', 'quantity', 'unit']);

        $harvest = $this->recordHarvest();
        $saleUrl = route('admin.projects.harvests.sales.store', [$this->projectId, $harvest]);
        $this->postJson($saleUrl, $this->sale('1', '-0.01'))->assertUnprocessable()->assertJsonValidationErrors('unit_price');
        $this->postJson($saleUrl, array_replace($this->sale('1', '2'), ['sale_date' => $this->yesterday]))
            ->assertUnprocessable()->assertJsonValidationErrors('sale_date');

        $otherProject = UuidRecord::insert(DB::table('projects'), [
            'association_id' => $this->associationId, 'project_code' => 'AQ-002', 'project_name' => 'Other project',
            'created_by' => $this->admin->id,
        ]);
        $this->postJson(route('admin.projects.harvests.sales.store', [$otherProject, $harvest]), $this->sale('1', '2'))
            ->assertNotFound();
        $this->assertDatabaseCount('project_harvest_sales', 0);
    }

    public function test_visit_writes_follow_assignment_dates_and_preserve_the_original_officer(): void
    {
        $replacement = User::factory()->create(['staff_role' => 'field_officer']);
        $url = route('field-officer.projects.visits.store', $this->projectId);
        $data = [
            'visit_date' => $this->yesterday, 'visit_type' => 'Regular',
            'observations' => 'Cages inspected.', 'recommendations' => 'Repair a net.',
        ];
        $this->postJson($url, $data)->assertUnauthorized();
        $this->actingAs($this->admin, 'web')->postJson($url, $data)->assertForbidden();
        $this->actingAs($replacement, 'web')->postJson($url, $data)->assertNotFound();

        $this->actingAs($this->officer, 'web')->postJson($url, $data + ['field_officer_id' => $replacement->id, 'implementation_status' => 'Completed'])
            ->assertCreated()->assertJsonPath('field_officer_id', $this->officer->id)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($url, $data + ['follow_up_date' => now('Asia/Manila')->subDays(2)->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('follow_up_date');

        DB::table('field_assignments')->where('id', $this->assignmentId)->update(['ends_on' => $this->today]);
        $this->assign($replacement, $this->today);
        $this->postJson($url, array_replace($data, ['visit_date' => $this->today]))->assertNotFound();
        $this->actingAs($replacement, 'web')->postJson($url, $data)->assertNotFound();
        $this->postJson($url, array_replace($data, ['visit_date' => $this->today, 'visit_type' => 'Follow-up']))
            ->assertCreated()->assertJsonPath('field_officer_id', $replacement->id);

        $project = Project::query()->findOrFail($this->projectId);
        $this->assertSame([$this->officer->id, $replacement->id], $project->monitoringVisits()->orderBy('id')->pluck('field_officer_id')->all());
        $this->assertSame('Not Started', $project->implementation_status);
    }

    public function test_postgresql_protects_monitoring_rows_and_rejects_invalid_values(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('This check requires PostgreSQL monitoring constraints and row-level security.');
        }

        $this->actingAs($this->admin, 'web');
        $harvest = $this->recordHarvest();
        $this->assertPostgresCheck(fn () => DB::table('project_harvests')->where('id', $harvest)->update(['quantity' => '0']), 'project_harvests_quantity_check');
        $this->assertPostgresCheck(fn () => UuidFixtures::insert(DB::table('project_harvest_sales'), [
            'harvest_id' => $harvest, 'recorded_by' => $this->admin->id,
            'sale_date' => $this->today, 'quantity_sold' => '1', 'unit_price' => 'NaN',
        ]), 'project_harvest_sales_unit_price_check');
        $this->assertPostgresCheck(fn () => UuidFixtures::insert(DB::table('project_monitoring_visits'), [
            'project_id' => $this->projectId, 'field_officer_id' => $this->officer->id,
            'visit_date' => $this->today, 'visit_type' => 'Regular', 'follow_up_date' => $this->yesterday,
            'observations' => 'Checked the harvest.', 'recommendations' => 'Review the next cycle.',
        ]), 'project_monitoring_visits_dates_check');
        $this->assertPostgresCheck(fn () => DB::table('projects')->where('id', $this->projectId)->update(['project_type' => 'Other']), 'projects_type_check');
        $this->assertPostgresCheck(fn () => DB::table('projects')->where('id', $this->projectId)->update(['implementation_type' => 'Individual']), 'projects_implementation_type_check');

        $this->assertSame(3, (int) DB::scalar(<<<'SQL'
            SELECT count(*) FROM pg_catalog.pg_class WHERE relrowsecurity AND oid IN (
                'assocmap.project_harvests'::regclass,
                'assocmap.project_harvest_sales'::regclass,
                'assocmap.project_monitoring_visits'::regclass
            )
            SQL));
    }

    private function assign(User $officer, string $startsOn): string
    {
        return UuidRecord::insert(DB::table('field_assignments'), [
            'association_id' => $this->associationId, 'field_officer_id' => $officer->id,
            'capacity_slot' => 1, 'starts_on' => $startsOn,
        ]);
    }

    private function recordHarvest(): string
    {
        return $this->postJson(route('admin.projects.harvests.store', $this->projectId), [
            'cycle_id' => $this->cycleId, 'harvest_date' => $this->today, 'quantity' => '10.00', 'unit' => 'kg', 'recorded_by' => $this->officer->id,
        ])->assertCreated()->assertJsonPath('recorded_by', $this->admin->id)->json('id');
    }

    private function sale(string $quantity, string $price): array
    {
        return ['sale_date' => $this->today, 'quantity_sold' => $quantity, 'unit_price' => $price];
    }

    private function assertPostgresCheck(callable $write, string $constraint): void
    {
        try {
            DB::transaction($write);
            $this->fail("Expected {$constraint} to reject the write.");
        } catch (QueryException $exception) {
            $this->assertSame('23514', $exception->getCode());
            $this->assertStringContainsString($constraint, $exception->getMessage());
        }
    }
}
