<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MembershipEligibility;
use App\Support\RosterIdentity;
use App\Support\UuidRecord;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;
use Mockery;
use Tests\Support\AssociationTestCase;

class FieldOfficerApplicationTest extends AssociationTestCase
{
    private string $association;

    private string $application;

    private string $review;

    private string $number;

    private const QUEUE = '/field-officer/member-applications';

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.private_uploads' => 'r2']);
        Storage::fake('r2');
        Mail::fake();
        $this->association = $this->existingAssociation(1)->id;
        $this->application = $this->applicant($this->association, 'Taylor');
        $this->review = '/field-officer/membership-applications/'.$this->application;
        $secret = strtoupper(bin2hex(random_bytes(16)));
        $this->number = 'AM-TR-20261127-000015-'.$secret;
        DB::table('membership_applications')->where('id', $this->application)->update([
            'tracking_number' => 'AM-TR-20261127-000015', 'tracking_access_hash' => Hash::make($secret),
            'encrypted_details' => Crypt::encryptString(json_encode([
                'sex' => 'Female', 'address' => 'Synthetic Street', 'barangay' => 'Another Barangay',
                'municipality' => 'Test Municipality', 'id_type' => 'PhilSys ID', 'livelihood' => 'Gleaning',
                'reason' => 'Join the coastal group',
            ])),
        ]);
        $this->actingAs($this->officer);
    }

    private function applicant(string $association, string $first): string
    {
        return UuidRecord::insert(DB::table('membership_applications'), [
            'association_id' => $association, 'first_name' => $first, 'last_name' => 'Reyes',
            'birth_date' => '2000-11-28', 'contact_number' => '09123456789', 'contact_email' => $first.'@example.test',
            'submitted_at' => '2026-11-27T08:00:00+08:00', 'consented_at' => '2026-11-27T08:00:01+08:00',
        ]);
    }

    private function documents(): array
    {
        $files = [
            ['Valid ID: PhilSys ID (front)', 'image/jpeg', UploadedFile::fake()->image('front.jpg')->get()],
            ['Valid ID: PhilSys ID (back)', 'image/png', UploadedFile::fake()->image('back.png')->get()],
            ['2x2 ID photo', 'image/jpeg', UploadedFile::fake()->image('portrait.jpg')->get()],
            ['Residency / clearance', 'application/pdf', '%PDF-1.4 synthetic proof'],
            ['Barangay Certificate of Fishing or Livelihood', 'application/pdf', '%PDF-1.4 optional proof'],
        ];
        $metadata = [];
        foreach ($files as $index => [$type, $mime, $content]) {
            $path = 'membership-applications/synthetic/'.$index.'.enc';
            Storage::disk('r2')->put($path, Crypt::encryptString($content));
            $metadata[] = compact('type', 'mime', 'path') + ['name' => 'Evidence '.$index];
        }
        DB::table('membership_applications')->where('id', $this->application)
            ->update(['encrypted_documents' => Crypt::encryptString(json_encode($metadata))]);

        return $files;
    }

    private function attendance(int $hour): void
    {
        $base = ['association_id' => $this->association, 'recorded_by' => $this->admin->id];
        $meeting = UuidRecord::insert(DB::table('association_meetings'), $base + [
            'title' => 'Qualifying meeting', 'starts_at' => "2026-11-27T{$hour}:00:00+08:00",
            'status' => 'finalized', 'finalized_by' => $this->admin->id, 'finalized_at' => "2026-11-27T{$hour}:15:00+08:00",
        ]);
        UuidRecord::insert(DB::table('meeting_attendance'), $base + [
            'meeting_id' => $meeting, 'application_id' => $this->application,
        ]);
    }

    public function test_assignment_filters_and_pagination_scope_every_row(): void
    {
        $other = $this->existingAssociation(2, User::factory()->create(['staff_role' => 'field_officer']));
        $this->applicant($other->id, 'Outside');
        $this->attendance(10);
        $this->applicant($this->association, 'Second');
        $this->get(self::QUEUE)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Taylor Reyes')->assertSee('Residence: Another Barangay, Test Municipality')->assertSee('Test Barangay')
            ->assertSee('1 of 3 qualifying meetings')->assertSee('0 of 3 qualifying meetings')
            ->assertSee($this->review)->assertDontSee('Outside')->assertDontSee($other->name)->assertDontSee('Taylor@example.test');
        $this->get(self::QUEUE.'?q=Taylor&status=submitted')->assertOk()->assertSee('Taylor Reyes')->assertDontSee('Second Reyes');
        $this->get(self::QUEUE.'?status=approved')->assertOk()->assertDontSee('Taylor Reyes');
        $this->get(self::QUEUE.'?association='.$other->id)->assertNotFound();
        $this->get(route('membership-applications.index', $other))->assertNotFound();
        foreach (range(1, 25) as $index) {
            $this->applicant($this->association, 'Page'.$index);
        }
        $this->get(self::QUEUE.'?status=submitted')->assertOk()->assertSee('Page 1 of 2')->assertSee('status=submitted&amp;page=2', false);
        $this->get(self::QUEUE.'?status=submitted&page=2')->assertOk()->assertSee('Page 2 of 2')->assertDontSee('Outside');
    }

    public function test_each_request_rechecks_the_current_assignment_and_role(): void
    {
        $this->documents();
        $this->get($this->review)->assertOk();
        DB::table('field_assignments')->where('association_id', $this->association)->update(['ends_on' => '2026-11-28']);
        $this->get(self::QUEUE)->assertOk()->assertDontSee('Taylor Reyes');
        $this->get($this->review)->assertNotFound();
        $this->get($this->review.'/documents/0?preview=1')->assertNotFound();
        $this->postJson($this->review.'/verify', ['verified' => true])->assertNotFound();
        foreach ([$this->admin, User::factory()->create()] as $actor) {
            $this->actingAs($actor)->get(self::QUEUE)->assertForbidden();
            $this->get($this->review)->assertForbidden();
            $this->get($this->review.'/documents/0')->assertForbidden();
            $this->postJson($this->review.'/verify', ['verified' => true])->assertForbidden();
        }
        $this->assertDatabaseHas('membership_applications', ['id' => $this->application, 'status' => 'submitted']);
    }

    public function test_private_review_and_all_five_files_are_scoped_and_decrypted(): void
    {
        $files = $this->documents();
        $this->get($this->review)->assertOk()->assertSee('Age at submission: 25')->assertSee('Taylor Reyes')
            ->assertSee('Another Barangay')->assertSee('Join the coastal group')->assertSee('Gleaning')->assertSee('Consent recorded')
            ->assertSee('Confirm verification')->assertDontSee('synthetic/')->assertDontSee($this->number)
            ->assertSee('Return for correction')->assertSee('Decline application')->assertDontSee('Approve application');
        foreach ($files as $index => [$type, $mime, $content]) {
            $url = $this->review.'/documents/'.$index;
            $this->get($url)->assertOk()->assertHeader('Content-Disposition', 'attachment')->assertContent($content);
            $this->get($url.'?preview=1')->assertOk()->assertHeader('Content-Type', $mime)
                ->assertHeader('Content-Disposition', 'inline')->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Cache-Control', 'no-store, private')->assertContent($content);
        }
    }

    public function test_prior_evidence_is_private_and_rechecks_assignment(): void
    {
        $files = $this->documents();
        $original = DB::table('membership_applications')->where('id', $this->application)->first();
        $previous = json_decode(Crypt::decryptString($original->encrypted_documents), true);
        $details = json_decode(Crypt::decryptString($original->encrypted_details), true);
        $details['superseded_documents'][1] = [$previous[0]];
        DB::table('membership_applications')->where('id', $this->application)->update([
            'encrypted_details' => Crypt::encryptString(json_encode($details)),
            'encrypted_documents' => Crypt::encryptString(json_encode([$previous[1]])),
        ]);
        $this->get($this->review)->assertOk()->assertSee('Replaced documents from revision 1')->assertDontSee($previous[0]['path']);
        $url = $this->review.'/documents/0';
        $this->get($url)->assertContent($files[1][2]);
        $this->get($url.'?revision=1&preview=1')->assertOk()->assertContent($files[0][2])->assertHeader('Cache-Control', 'no-store, private');
        $this->get($url.'?revision=2')->assertNotFound();
        $this->actingAs($this->admin)->get($url.'?revision=1')->assertForbidden();
    }

    public function test_unavailable_objects_invalid_ciphertext_and_unreadable_metadata_are_private(): void
    {
        $this->documents();
        Storage::disk('r2')->delete('membership-applications/synthetic/0.enc');
        Storage::disk('r2')->put('membership-applications/synthetic/1.enc', 'invalid');
        Storage::disk('r2')->put('membership-applications/synthetic/2.enc', Crypt::encryptString('<html>untrusted</html>'));
        foreach ([0, 1, 2, 99] as $index) {
            $this->get($this->review.'/documents/'.$index.'?preview=1')->assertNotFound()
                ->assertHeader('Cache-Control', 'no-store, private')->assertSee('document is unavailable')->assertDontSee('synthetic/');
        }
        DB::table('membership_applications')->where('id', $this->application)->update(['encrypted_documents' => 'invalid']);
        $this->get($this->review)->assertOk()->assertSee('document list could not be read');
        $this->get($this->review.'/documents/0')->assertNotFound();
    }

    public function test_private_storage_denial_does_not_expose_provider_details(): void
    {
        $this->documents();
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('get')->once()->andThrow(UnableToReadFile::fromLocation('synthetic/0.enc', 'Access denied'));
        Storage::set('r2', $disk);
        $this->get($this->review.'/documents/0')->assertNotFound()->assertSee('document is unavailable')
            ->assertHeader('Cache-Control', 'no-store, private')->assertDontSee('synthetic/')->assertDontSee('Access denied');
    }

    public function test_confirmation_is_required_and_a_retry_cannot_rewrite_verification(): void
    {
        $this->postJson($this->review.'/verify', ['verified' => false])->assertJsonValidationErrors('verified');
        $this->postJson($this->review.'/verify', ['verified' => true, 'fishr_number' => "bad\nvalue"])->assertJsonValidationErrors('fishr_number');
        $this->post($this->review.'/verify', ['verified' => '1'])->assertRedirect($this->review);
        $row = DB::table('membership_applications')->find($this->application);
        $this->assertSame($this->officer->id, $row->verified_by);
        $this->assertNotNull($row->verified_at);
        $this->assertNull($row->membership_id);
        $this->postJson($this->review.'/verify', ['verified' => true, 'fishr_number' => '123'])->assertUnprocessable();
        $this->assertDatabaseHas('membership_applications', ['id' => $this->application, 'status' => 'verified',
            'verified_at' => $row->verified_at, 'fishr_number' => null, 'rsbsa_number' => null]);
        $this->postJson('/track-application', ['tracking_number' => $this->number])->assertOk()
            ->assertJsonPath('status', 'verified')->assertJsonPath('attendance.streak', 0)->assertJsonMissingPath('verified_by');
        $this->postJson('/member/membership-applications/'.$this->application.'/decision', ['decision' => 'approved'])->assertForbidden();
    }

    public function test_three_prior_meetings_trigger_exactly_one_automatic_membership(): void
    {
        foreach ([10, 11, 12] as $hour) {
            $this->attendance($hour);
        }
        $this->get(self::QUEUE)->assertOk()->assertSee('3 of 3 qualifying meetings');
        $this->postJson($this->review.'/verify', ['verified' => true, 'rsbsa_number' => '000123'])
            ->assertOk()->assertJsonPath('status', 'approved');
        $this->postJson($this->review.'/verify', ['verified' => true])->assertUnprocessable();
        $this->assertSame(1, DB::table('memberships')->where('association_id', $this->association)->count());
        $this->assertDatabaseHas('membership_applications', ['id' => $this->application, 'acceptance_method' => 'automatic']);
        $this->postJson('/track-application', ['tracking_number' => $this->number])->assertOk()
            ->assertJsonPath('status', 'approved')->assertJsonPath('attendance.streak', 3);
    }

    public function test_overlapping_membership_cannot_be_overridden_by_confirmation(): void
    {
        $this->rosterMatch(null);
        $this->get($this->review)->assertOk()->assertSee(MembershipEligibility::OVERLAP)->assertDontSee('Confirm verification');
        $this->postJson($this->review.'/verify', ['verified' => true, 'distinct_identity_reviewed' => true])
            ->assertUnprocessable()->assertJsonPath('errors.application.0', MembershipEligibility::OVERLAP);
    }

    public function test_distinct_identity_confirmation_fails_closed_without_the_policy_column(): void
    {
        if (Schema::hasColumn('membership_applications', 'distinct_identity_review')) {
            $this->markTestSkipped('Requires the pre-migration schema.');
        }
        $this->rosterMatch('Different');
        $this->get($this->review)->assertOk()->assertSee('membership policy database update')->assertDontSee('Confirm verification');
        $this->postJson($this->review.'/verify', ['verified' => true])->assertUnprocessable()
            ->assertJsonPath('errors.application.0', MembershipEligibility::REVIEW);
        $this->postJson($this->review.'/verify', ['verified' => true, 'distinct_identity_reviewed' => true])
            ->assertUnprocessable()->assertJsonPath('errors.application.0', 'Distinct identity review requires the membership policy database update.');
        $this->assertDatabaseHas('membership_applications', ['id' => $this->application, 'verified_by' => null, 'status' => 'submitted']);
    }

    public function test_migrated_schema_records_a_distinct_person_only_after_confirmation(): void
    {
        if (! Schema::hasColumn('membership_applications', 'distinct_identity_review')) {
            $this->markTestSkipped('Requires the owner-applied membership identity migration.');
        }
        $this->rosterMatch('Different');
        $this->get($this->review)->assertOk()->assertSee('name="distinct_identity_reviewed"', false);
        $this->postJson($this->review.'/verify', ['verified' => true])->assertUnprocessable();
        $this->postJson($this->review.'/verify', ['verified' => true, 'distinct_identity_reviewed' => true])
            ->assertOk()->assertJsonPath('status', 'verified');
        $this->assertNotNull(DB::table('membership_applications')->where('id', $this->application)->value('distinct_identity_review'));
    }

    private function rosterMatch(?string $middle): void
    {
        $identity = ['first_name' => 'Taylor', 'middle_name' => $middle, 'last_name' => 'Reyes', 'birth_date' => '2000-11-28'];
        UuidRecord::insert(DB::table('memberships'), $identity + RosterIdentity::columns($identity) + [
            'association_id' => $this->existingAssociation(2)->id, 'joined_on' => '2026-11-27',
        ]);
    }
}
