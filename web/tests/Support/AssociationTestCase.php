<?php

namespace Tests\Support;

use App\Models\Association;
use App\Models\User;
use App\Services\QrAttendance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        $region = DB::table('regions')->insertGetId(['name' => 'Test Region', 'psgc_code' => '0700000000']);
        $province = DB::table('provinces')->insertGetId([
            'region_id' => $region, 'name' => 'Test Province', 'psgc_code' => '0702200000',
        ]);
        $municipality = DB::table('municipalities')->insertGetId([
            'province_id' => $province, 'name' => 'Test Municipality', 'psgc_code' => '0702201000',
        ]);
        $this->barangayId = DB::table('barangays')->insertGetId([
            'municipality_id' => $municipality, 'name' => 'Test Barangay', 'psgc_code' => '0702201001',
        ]);
    }

    protected function existingAssociation(int $slot): Association
    {
        return DB::transaction(function () use ($slot) {
            $id = DB::table('associations')->insertGetId([
                'name' => 'Existing Association '.$slot, 'barangay_id' => $this->barangayId,
                'coverage_from' => '2026-11-27', 'created_by' => $this->admin->id,
            ]);
            DB::table('field_assignments')->insert([
                'association_id' => $id, 'field_officer_id' => $this->officer->id,
                'capacity_slot' => $slot, 'starts_on' => '2026-11-27',
            ]);

            return Association::query()->findOrFail($id);
        });
    }

    protected function confirmQrRoster(User $secretary, int|string $association, int|string $meeting, array $presentIds): void
    {
        $service = app(QrAttendance::class);
        $service->open($secretary, (string) $association, (string) $meeting);
        foreach ($presentIds as $applicationId) {
            $application = DB::table('membership_applications')->find($applicationId);
            if (! $application->tracking_access_hash) {
                DB::table('membership_applications')->where('id', $applicationId)->update(['tracking_access_hash' => hash('sha256', (string) $applicationId)]);
                $application = DB::table('membership_applications')->find($applicationId);
            }
            $grant = $service->authorizeTracking($application, 'fixture-applicant-'.$applicationId);
            $token = $service->issue($grant, 'fixture-applicant-'.$applicationId, (string) $meeting)['token'];
            $receipt = $service->scan($secretary, 'fixture-secretary', (string) $association, (string) $meeting, $token)['receipt'];
            $service->confirm($secretary, 'fixture-secretary', (string) $association, (string) $meeting, $receipt);
        }
        $summary = $service->summary($secretary, (string) $association, (string) $meeting);
        $service->summary($secretary, (string) $association, (string) $meeting, $summary['version']);
    }

    protected function assertPrivateFailure(TestResponse $response, string $route): void
    {
        $id = $response->headers->get('X-Request-Id');
        $this->assertNotEmpty($id);
        $response->assertSee($id)->assertHeader('Cache-Control', 'no-store, private');
        // Audited routes emit only the allowed event, failure category and response reference.
        $event = match ($route) {
            'admin.associations.members.update' => 'membership.contact_updated',
            'admin.associations.store' => 'association.established',
        };
        Log::shouldHaveReceived('warning')->once()->with('Audit workflow encountered an infrastructure failure.', [
            'event' => $event, 'category' => 'database', 'reference_id' => $id,
        ]);
    }
}
