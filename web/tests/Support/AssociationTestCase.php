<?php

namespace Tests\Support;

use App\Models\Association;
use App\Models\User;
use App\Support\UuidRecord;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class AssociationTestCase extends TestCase
{
    use RefreshAssocMapDatabase;

    protected User $admin;

    protected User $officer;

    protected int $barangayId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-11-28 00:30:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->officer = User::factory()->create([
            'staff_role' => 'field_officer', 'first_name' => 'Assigned', 'last_name' => 'Officer',
        ]);
        $region = DB::table('regions')->where('psgc_code', '0700000000')->value('id')
            ?? DB::table('regions')->insertGetId(['name' => 'Test Region', 'psgc_code' => '0700000000']);
        $province = DB::table('provinces')->where('psgc_code', '0702200000')->value('id')
            ?? DB::table('provinces')->insertGetId([
                'region_id' => $region, 'name' => 'Test Province', 'psgc_code' => '0702200000',
            ]);
        $municipality = DB::table('municipalities')->insertGetId([
            'province_id' => $province, 'name' => 'Test Municipality', 'psgc_code' => '0702201000',
        ]);
        $this->barangayId = DB::table('barangays')->insertGetId([
            'municipality_id' => $municipality, 'name' => 'Test Barangay', 'psgc_code' => '0702201001',
        ]);
    }

    protected function existingAssociation(int $slot, ?User $assignee = null): Association
    {
        return DB::transaction(function () use ($slot, $assignee) {
            $id = UuidRecord::insert(DB::table('associations'), [
                'name' => 'Existing Association '.$slot, 'barangay_id' => $this->barangayId,
                'coverage_from' => '2026-11-27', 'created_by' => $this->admin->id,
            ]);
            UuidFixtures::insert(DB::table('field_assignments'), [
                'association_id' => $id, 'field_officer_id' => ($assignee ?? $this->officer)->id,
                'capacity_slot' => $slot, 'starts_on' => '2026-11-27',
            ]);

            return Association::query()->findOrFail($id);
        });
    }

    protected function receivingSite(string $project): string
    {
        return UuidRecord::insert(DB::table('project_sites'), [
            'project_id' => $project, 'barangay_id' => $this->barangayId,
            'name' => 'Receiving site', 'longitude' => 123.9, 'latitude' => 10.3,
        ]);
    }

    protected function readyReceivingSite(string $project): string
    {
        $existing = DB::table('project_sites')->where('project_id', $project)->where('readiness', 'ready')->value('id');
        if ($existing !== null) {
            return $existing;
        }
        $site = $this->receivingSite($project);
        $this->actingAs($this->officer)->patchJson("/projects/$project/sites/$site/readiness", ['readiness' => 'ready'])->assertNoContent();

        return $site;
    }

    protected function projectSecretary(string $project): User
    {
        $association = DB::table('projects')->where('id', $project)->value('association_id');
        $existing = DB::table('officer_terms')->join('memberships', 'memberships.id', '=', 'officer_terms.membership_id')
            ->where('officer_terms.association_id', $association)->where('officer_terms.position', 'secretary')->value('memberships.user_id');
        if ($existing !== null) {
            return User::query()->findOrFail($existing);
        }
        $secretary = User::factory()->create(['staff_role' => null]);
        $membership = UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association, 'user_id' => $secretary->id,
            'first_name' => 'Project', 'last_name' => 'Secretary', 'joined_on' => '2026-11-27',
        ]);
        UuidFixtures::insert(DB::table('officer_terms'), [
            'association_id' => $association, 'membership_id' => $membership,
            'position' => 'secretary', 'starts_on' => '2026-11-27', 'appointed_by' => $this->admin->id,
        ]);

        return $secretary;
    }

    protected function scheduleTestInput(string $project, array $input): string
    {
        if (isset($input['stock_type']) && ! isset($input['site_id'])) {
            $input['site_id'] = $this->readyReceivingSite($project);
        }

        return $this->actingAs($this->officer)->postJson("/field-officer/projects/$project/deliveries", $input + [
            'status' => 'scheduled', 'input_plan' => true,
        ])->assertCreated()->json('id');
    }

    protected function submitTestProof(string $project, string $plan, array $proof = []): string
    {
        $response = $this->actingAs($this->projectSecretary($project))
            ->postJson("/member/projects/$project/deliveries/$plan/receipts", $proof + [
                'receiver_name' => 'Recorded Receiver', 'receipt_key' => (string) Str::uuid(),
            ])->assertCreated();
        $this->actingAs($this->officer);

        return $response->json('id');
    }

    protected function confirmTestReceipt(string $project, string $plan, array $receipt): TestResponse
    {
        return $this->actingAs($this->officer)->postJson("/field-officer/projects/$project/deliveries/$plan/receipts", $receipt);
    }

    protected function stockTestReceipt(string $project, string $receipt, string $quantity, string $date, string $cycle = 'new', ?string $key = null): TestResponse
    {
        return $this->actingAs($this->officer)->postJson("/projects/$project/production/stocking", [
            'stocking_key' => $key ?? (string) Str::uuid(), 'delivery_id' => $receipt,
            'stocked_on' => $date, 'quantity' => $quantity, 'cycle_selection' => $cycle,
        ]);
    }

    protected function assertPrivateFailure(TestResponse $response, string $route): void
    {
        $id = $response->headers->get('X-Request-Id');
        $this->assertNotEmpty($id);
        $response->assertSee($id)->assertHeader('Cache-Control', 'no-store, private');
        Log::shouldHaveReceived('error')->once();
        Log::shouldHaveReceived('error')->once()->with('Association database request failed.', [
            'request_id' => $id, 'route' => $route, 'sqlstate' => '23514',
        ]);
    }
}
