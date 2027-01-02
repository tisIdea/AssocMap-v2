<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\QrAttendance;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\AssociationTestCase;

final class QrAttendanceTest extends AssociationTestCase
{
    public function test_qr_confirmation_is_single_use_and_closure_derives_absence(): void
    {
        $association = $this->existingAssociation(1);
        $secretary = User::factory()->create(['staff_role' => null]);
        $member = DB::table('memberships')->insertGetId(['association_id' => $association->id, 'user_id' => $secretary->id,
            'first_name' => 'Test', 'last_name' => 'Secretary', 'joined_on' => '2026-11-27']);
        DB::table('officer_terms')->insert(['association_id' => $association->id, 'membership_id' => $member, 'position' => 'secretary', 'starts_on' => '2026-11-27', 'appointed_by' => $this->admin->id]);
        $meeting = DB::table('association_meetings')->insertGetId(['association_id' => $association->id, 'title' => 'Meeting', 'starts_at' => '2026-11-27 16:00:00', 'recorded_by' => $secretary->id]);
        $app = $this->applicant($association->id, 'first');
        $absent = $this->applicant($association->id, 'second');
        $service = app(QrAttendance::class);
        $grant = $service->authorizeTracking(DB::table('membership_applications')->find($app), 'applicant-session');
        $base = "/member/associations/{$association->id}/meetings/{$meeting}";
        $this->actingAs($this->admin)->postJson("$base/qr/open")->assertForbidden();
        $this->actingAs($secretary)->postJson("$base/qr/open")->assertOk();
        $this->putJson("$base/attendance", ['applicants' => [$app => 'present']])->assertUnprocessable();
        $token = $service->issue($grant, 'applicant-session', (string) $meeting)['token'];
        $this->travel(20)->seconds();
        $fresh = $service->issue($grant, 'applicant-session', (string) $meeting)['token'];
        $this->postJson("$base/qr/scan", ['token' => $token])->assertUnprocessable();
        $scan = $this->postJson("$base/qr/scan", ['token' => $fresh])->assertOk()->assertJsonPath('name', 'First Applicant');
        $receipt = $scan->json('receipt');
        $browserSession = $scan->getCookie(config('session.cookie'))->getValue();
        $this->assertSame(hash('sha256', $browserSession), DB::table('qr_attendance_roster')->where('application_id', $app)->value('secretary_session_digest'));
        $this->assertDatabaseCount('meeting_attendance', 0);
        $this->assertDatabaseHas('qr_attendance_roster', ['application_id' => $app, 'checked_in_at' => null]);
        $stale = $this->postJson("$base/qr/summary")->assertOk()->assertJsonPath('present', 0)->json('version');
        $this->travel(20)->seconds();
        $service->issue($grant, 'applicant-session', (string) $meeting);
        $this->postJson("$base/qr/confirm", ['receipt' => $receipt])->assertUnprocessable();
        $this->withCredentials()->withCookie(config('session.cookie'), $browserSession);
        $time = $this->postJson("$base/qr/confirm", ['receipt' => $receipt])->assertOk()->json('checked_in_at');
        $this->postJson("$base/qr/confirm", ['receipt' => $receipt])->assertOk()->assertJsonPath('checked_in_at', $time);
        $this->postJson("$base/qr/scan", ['token' => $fresh])->assertOk()->assertJsonPath('checked_in_at', $time);
        $this->assertDatabaseCount('meeting_attendance', 0);
        $this->postJson("$base/qr/summary", ['version' => $stale])->assertUnprocessable();
        $absentGrant = $service->authorizeTracking(DB::table('membership_applications')->find($absent), 'absent-session');
        $absentToken = $service->issue($absentGrant, 'absent-session', (string) $meeting)['token'];
        $pending = $this->postJson("$base/qr/scan", ['token' => $absentToken])->assertOk()->json('receipt');
        $this->travel(31)->seconds();
        $this->postJson("$base/qr/confirm", ['receipt' => $pending])->assertUnprocessable();
        $this->postJson("$base/qr/confirm", ['receipt' => $pending, 'cancel' => true])->assertOk()->assertJsonPath('cancelled', true);
        $summary = $this->postJson("$base/qr/summary")->assertOk()->assertJsonPath('present', 1)->assertJsonPath('absent', 1)->json('version');
        $this->postJson("$base/qr/summary", ['version' => $summary])->assertOk()->assertJsonPath('closed', true);
        $this->assertDatabaseHas('meeting_attendance', ['meeting_id' => $meeting, 'application_id' => $app, 'present' => true]);
        $this->assertDatabaseHas('meeting_attendance', ['meeting_id' => $meeting, 'application_id' => $absent, 'present' => false]);
        $this->postJson("$base/qr/summary", ['version' => $summary])->assertOk();
        $this->assertDatabaseCount('meeting_attendance', 2);
        $this->patchJson($base, ['status' => 'finalized'])->assertNoContent();
        $this->assertDatabaseHas('association_meetings', ['id' => $meeting, 'status' => 'finalized']);
    }

    public function test_private_tracking_grant_is_scoped_and_revoked_on_reset(): void
    {
        $association = $this->existingAssociation(1);
        $application = $this->applicant($association->id, 'tracking');
        DB::table('membership_applications')->where('id', $application)->update([
            'tracking_number' => 'AM-CE-20261128-000001',
            'encrypted_details' => Crypt::encryptString('{}'),
            'encrypted_documents' => Crypt::encryptString('[]'),
        ]);
        $this->postJson('/track-application/meetings')->assertForbidden();
        $lookup = $this->postJson('/track-application', ['tracking_number' => 'AM-CE-20261128-000001-'.str_repeat('A', 32)])->assertOk();
        $this->withCredentials()->withCookie(config('session.cookie'), $lookup->getCookie(config('session.cookie'))->getValue());
        $this->postJson('/track-application/meetings')->assertOk()->assertJsonPath('attendance_streak', 0)->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson('/track-application/reset')->assertOk();
        $this->postJson('/track-application/meetings')->assertForbidden();
        $this->assertNotNull(DB::table('attendance_tracking_grants')->value('revoked_at'));
    }

    private function applicant(int $association, string $name): int
    {
        return DB::table('membership_applications')->insertGetId([
            'association_id' => $association, 'first_name' => ucfirst($name), 'last_name' => 'Applicant',
            'birth_date' => '1990-01-01', 'contact_email' => "$name@example.test", 'consented_at' => '2026-11-26 00:00:00',
            'tracking_access_hash' => Hash::make(str_repeat('A', 32)), 'status' => 'submitted',
        ]);
    }
}
