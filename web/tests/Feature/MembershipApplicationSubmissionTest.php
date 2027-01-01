<?php

// Checks validation and encrypted storage of membership submissions.

namespace Tests\Feature;

use App\Http\Controllers\AssociationDiscoveryController;
use App\Mail\AccountMessage;
use App\Models\User;
use App\Services\MembershipApplications;
use App\Support\UuidRecord;
use Carbon\Carbon;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\MembershipEmailFixture;
use Tests\Support\RefreshAssocMapDatabase;
use Tests\TestCase;

class MembershipApplicationSubmissionTest extends TestCase
{
    use RefreshAssocMapDatabase;

    private function association(): string
    {
        // Create real parent records instead of disabling foreign keys inside a transaction.
        $region = DB::table('regions')->where('psgc_code', '0700000000')->value('id')
            ?? DB::table('regions')->insertGetId(['name' => 'Example Region', 'psgc_code' => '0700000000']);
        $province = DB::table('provinces')->where('psgc_code', '0702200000')->value('id')
            ?? DB::table('provinces')->insertGetId(['region_id' => $region, 'name' => 'Example Province', 'psgc_code' => '0702200000']);
        $municipality = DB::table('municipalities')->insertGetId(['province_id' => $province, 'name' => 'Example Municipality', 'psgc_code' => '0722010000']);
        $barangay = DB::table('barangays')->insertGetId(['municipality_id' => $municipality, 'name' => 'Example Barangay', 'psgc_code' => '0722010001']);
        $user = User::factory()->create();

        $association = UuidRecord::insert(DB::table('associations'), [
            'name' => 'Example Association', 'barangay_id' => $barangay, 'created_by' => $user->id,
            'coverage_from' => '2020-01-01', 'membership_applications_open' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->post("/application/municipalities/{$municipality}/associations/{$association}/apply")->assertRedirect('/application/form');

        return $association;
    }

    private function application(string $association): array
    {
        $this->withSession(MembershipEmailFixture::application($association, 'maria@example.test'));
        $barangay = DB::table('associations')->where('id', $association)->value('barangay_id');
        $municipality = DB::table('barangays')->where('id', $barangay)->value('municipality_id');

        return [
            'association_id' => $association, 'id_type' => 'PhilSys ID',
            'first_name' => 'Maria', 'last_name' => 'Sample', 'birth_date' => '1990-01-20', 'sex' => 'Female',
            'mobile' => '09123456789', 'email' => 'maria@example.test', 'municipality_id' => $municipality, 'barangay_id' => $barangay,
            'address' => 'Example Street', 'livelihood' => 'Fishing', 'privacy_accepted' => '1',
            'id_front' => UploadedFile::fake()->createWithContent('front.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII=')),
            'documents' => [UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII=')), UploadedFile::fake()->createWithContent('residency.pdf', '%PDF-1.4 example')],
            'document_types' => ['2x2 ID photo', 'Residency / clearance'],
        ];
    }

    public function test_membership_email_is_required_on_both_routes_and_future_meetings_are_sent_once(): void
    {
        Mail::fake();
        $disk = Storage::fake('local');
        $association = $this->association();
        $payload = $this->application($association);
        $this->withSession(['application_email' => null]);
        foreach (['/application', "/associations/$association/membership-applications"] as $route) {
            $this->postJson($route, $payload)->assertJsonValidationErrors('email');
        }
        $this->assertSame([], $disk->allFiles());
        Mail::assertNothingSent();

        $email = ['email' => $payload['email']];
        $this->postJson('/application/email/send', $email)->assertNoContent();
        $this->postJson('/application/email/send', $email)->assertTooManyRequests();
        $message = Mail::sent(AccountMessage::class)->sole();
        $this->assertTrue($message->hasTo($payload['email']));
        preg_match('/\b[0-9]{8}\b/', $message->messageText, $matches);
        $verify = $email + ['code' => $matches[0]];
        $this->postJson('/application/email/verify', ['email' => 'other@example.test'] + $verify)->assertJsonValidationErrors('code');
        $this->postJson('/application/email/verify', $verify)->assertNoContent();
        $this->postJson('/application/email/verify', $verify)->assertJsonValidationErrors('code');
        $this->postJson('/application', ['email' => 'other@example.test'] + $payload)->assertJsonValidationErrors('email');
        UuidRecord::insert(DB::table('association_meetings'), [
            'association_id' => $association, 'recorded_by' => User::factory()->create()->id,
            'title' => 'Future meeting', 'location' => 'Community hall', 'starts_at' => now()->addDay(),
        ]);
        $this->postJson('/application', $payload)->assertCreated()->assertSessionMissing('application_email');
        Mail::assertSent(AccountMessage::class, fn ($mail) => $mail->heading === 'Upcoming association meeting'
            && str_contains($mail->messageText, 'Future meeting') && $mail->hasTo($payload['email']));
        Mail::assertSentCount(3);
    }

    public function test_membership_email_codes_expire_and_exhaust_and_proof_is_bound_to_selection(): void
    {
        Mail::fake();
        $this->association();
        $email = ['email' => 'verify@example.test'];
        $send = '/application/email/send';
        $verify = '/application/email/verify';
        $this->postJson($send, $email)->assertNoContent();
        preg_match('/\b[0-9]{8}\b/', Mail::sent(AccountMessage::class)->sole()->messageText, $first);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($verify, $email + ['code' => '00000000'])->assertJsonValidationErrors('code');
        }
        $this->postJson($verify, $email + ['code' => $first[0]])->assertJsonValidationErrors('code');
        $this->travel(61)->seconds();
        $this->postJson($send, $email)->assertNoContent();
        preg_match('/\b[0-9]{8}\b/', Mail::sent(AccountMessage::class)->last()->messageText, $latest);
        $this->travel(10)->minutes();
        $this->postJson($verify, $email + ['code' => $latest[0]])->assertJsonValidationErrors('code');
        $this->postJson($send, $email)->assertNoContent();
        preg_match('/\b[0-9]{8}\b/', Mail::sent(AccountMessage::class)->last()->messageText, $fresh);
        $this->withSession([AssociationDiscoveryController::SELECTION => ['association_id' => (string) Str::uuid()]]);
        $this->postJson($verify, $email + ['code' => $fresh[0]])->assertForbidden();
    }

    public function test_age_is_checked_on_the_manila_birthday_even_when_the_client_claims_adulthood(): void
    {
        $disk = Storage::fake('local');
        $payload = $this->application($this->association());
        $payload['age'] = 35;
        $payload['birth_date'] = '2008-12-25';
        $url = route('public.application.store');
        $this->travelTo(Carbon::parse('2026-12-24 15:59:59 UTC'));
        $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('birth_date');
        $this->assertSame([], $disk->allFiles());
        $this->travel(1)->second();
        $users = DB::table('users')->count();
        $members = DB::table('memberships')->count();
        $payload['suffix'] = 'VII';
        $payload['id_back'] = $payload['id_front'];
        $receipt = $this->postJson($url, $payload)->assertCreated()->assertJsonPath('status', 'submitted');
        $this->assertStringStartsWith('AM-MS-20261225-', $receipt->json('tracking_number'));
        $this->assertDatabaseHas('membership_applications', ['suffix' => 'VII', 'status' => 'submitted']);
        $this->assertDatabaseCount('users', $users);
        $this->assertDatabaseCount('memberships', $members);
        $this->assertCount(4, $disk->allFiles());
    }

    public function test_invalid_dates_unconfirmed_sex_and_missing_consent_do_not_write(): void
    {
        $disk = Storage::fake('local');
        $payload = $this->application($this->association());
        $this->travelTo(Carbon::parse('2026-02-28 12:00 Asia/Manila'));
        foreach (['2007-02-29', '2027-01-01', 'not-a-date', '2008-02-29'] as $date) {
            $this->postJson(route('public.application.store'), ['birth_date' => $date] + $payload)
                ->assertUnprocessable()->assertJsonValidationErrors('birth_date');
        }
        unset($payload['privacy_accepted']);
        $this->postJson(route('public.application.store'), ['sex' => 'unknown'] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['sex', 'privacy_accepted']);
        $this->assertDatabaseCount('membership_applications', 0);
        $this->assertSame([], $disk->allFiles());
    }

    public function test_leap_day_applicant_qualifies_on_march_first_and_the_service_rechecks_age(): void
    {
        Storage::fake('local');
        $payload = $this->application($this->association());
        $this->travelTo(Carbon::parse('2026-03-01 00:00 Asia/Manila'));
        $payload['birth_date'] = '2008-02-29';
        $this->postJson(route('public.application.store'), $payload)->assertCreated();
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('at least 18');
        app(MembershipApplications::class)->submit($payload['association_id'], [
            'contact_email' => 'younger@example.test', 'birth_date' => '2008-03-02', 'consent' => true,
        ]);
    }

    public function test_id_and_residency_are_required_and_id_is_encrypted_with_a_server_chosen_name(): void
    {
        Storage::fake('local');
        $payload = $this->application($this->association());
        $withoutId = $payload;
        unset($withoutId['id_front']);
        $this->postJson('/application', $withoutId)->assertUnprocessable()->assertJsonValidationErrors('id_front');
        $withoutResidency = $payload;
        array_pop($withoutResidency['documents']);
        array_pop($withoutResidency['document_types']);
        $this->postJson('/application', $withoutResidency)->assertUnprocessable()->assertJsonValidationErrors('documents');
        $invalidId = array_replace($payload, ['id_front' => UploadedFile::fake()->createWithContent('id.pdf', '%PDF-1.4 example')]);
        $this->postJson('/application', $invalidId)->assertUnprocessable()->assertJsonValidationErrors('id_front');
        $oldDocument = $payload;
        $oldDocument['document_types'][1] = 'Other association-specific document';
        $this->postJson('/application', $oldDocument)->assertUnprocessable()->assertJsonValidationErrors('document_types.1');
        $payload['id_front'] = UploadedFile::fake()->createWithContent('private-name.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII='));
        $this->postJson('/application', $payload)->assertCreated();
        $documents = json_decode(Crypt::decryptString(DB::table('membership_applications')->value('encrypted_documents')), true, 512, JSON_THROW_ON_ERROR);
        $id = collect($documents)->firstWhere('type', 'Valid ID: PhilSys ID (front)');
        $this->assertSame('valid-id-front.png', $id['name']);
        $this->assertNotSame(file_get_contents($payload['id_front']->getRealPath()), Storage::disk('local')->get($id['path']));
        $this->assertSame(file_get_contents($payload['id_front']->getRealPath()), Crypt::decryptString(Storage::disk('local')->get($id['path'])));
    }

    public function test_direct_submissions_and_mismatched_residency_are_rejected(): void
    {
        Storage::fake('local');
        $association = $this->association();
        $payload = $this->application($association);
        $selection = session(AssociationDiscoveryController::SELECTION);
        $this->withSession([AssociationDiscoveryController::SELECTION => null])->postJson('/application', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('association_id');
        $this->withSession([AssociationDiscoveryController::SELECTION => $selection]);
        $this->postJson('/associations/not-a-uuid/membership-applications', $payload)->assertNotFound();
        $missing = (string) Str::uuid7();
        $this->postJson("/associations/$missing/membership-applications", $payload)->assertUnprocessable()->assertJsonValidationErrors('association_id');
        $other = UuidRecord::insert(DB::table('associations'), [
            'name' => 'Other open association', 'barangay_id' => $payload['barangay_id'],
            'created_by' => User::factory()->create()->id, 'coverage_from' => '2020-01-01',
            'membership_applications_open' => true,
        ]);
        $this->postJson('/application', array_replace($payload, ['association_id' => $other]))
            ->assertUnprocessable()->assertJsonValidationErrors('association_id');
        $this->postJson('/application', array_replace($payload, ['municipality_id' => 999]))
            ->assertUnprocessable()->assertJsonValidationErrors('municipality_id');

        $province = DB::table('municipalities')->where('id', $payload['municipality_id'])->value('province_id');
        $outside = DB::table('municipalities')->insertGetId(['province_id' => $province, 'name' => 'Outside', 'psgc_code' => '0722020000', 'is_active' => true]);
        $barangay = DB::table('barangays')->insertGetId(['municipality_id' => $outside, 'name' => 'Outside Barangay', 'psgc_code' => '0722020001']);
        $this->postJson('/application', array_replace($payload, ['barangay_id' => $barangay]))
            ->assertUnprocessable()->assertJsonValidationErrors('barangay_id');
        $this->assertDatabaseCount('membership_applications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_applicants_can_reside_in_a_different_barangay_within_the_same_municipality(): void
    {
        Storage::fake('local');
        $payload = $this->application($this->association());
        $barangay = DB::table('barangays')->insertGetId([
            'municipality_id' => $payload['municipality_id'], 'name' => 'Second Barangay', 'psgc_code' => '0722010002',
        ]);

        $this->postJson('/application', array_replace($payload, ['barangay_id' => $barangay]))->assertCreated();
        $details = json_decode(Crypt::decryptString(DB::table('membership_applications')->value('encrypted_details')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Second Barangay', $details['barangay']);
        $this->assertSame('Example Municipality', $details['municipality']);
    }

    public function test_stale_selection_cannot_submit_after_the_association_leaves_cebu(): void
    {
        Storage::fake('local');
        $payload = $this->application($this->association());
        $cebu = DB::table('provinces')->where('psgc_code', '0702200000')->first();
        $outside = DB::table('provinces')->insertGetId([
            'region_id' => $cebu->region_id, 'name' => 'Outside Cebu', 'psgc_code' => '0799900000',
        ]);
        DB::table('municipalities')->where('id', $payload['municipality_id'])->update(['province_id' => $outside, 'is_active' => true]);
        $this->postJson('/application', $payload)->assertUnprocessable()->assertJsonValidationErrors('municipality_id');
        $this->get('/application/form')->assertRedirect('/application');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_submission_encrypts_details_and_supporting_document_for_later_review(): void
    {
        config(['app.env' => 'production', 'filesystems.private_uploads' => 'r2']);
        $storage = Storage::fake('r2');
        $association = $this->association();
        $payload = $this->application($association);
        $payload['id_back'] = $payload['id_front'];
        $payload['documents'][] = UploadedFile::fake()->createWithContent('proof.pdf', '%PDF-1.4 example');
        $payload['document_types'][] = 'Barangay Certificate of Fishing or Livelihood';

        $response = $this->postJson(route('public.application.store'), $payload)->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonMissingPath('documents');
        $row = DB::table('membership_applications')->first();
        $this->assertSame($response->json('reference'), $row->reference);
        $this->assertSame('submitted', $row->status);
        $this->assertStringNotContainsString('Maria', $row->encrypted_details);
        $details = json_decode(Crypt::decryptString($row->encrypted_details), true);
        $this->assertSame('Maria', $details['first_name']);
        $documents = json_decode(Crypt::decryptString($row->encrypted_documents), true);
        $this->assertCount(5, $documents);
        $storage->assertExists($documents[0]['path']);
        $this->assertSame('2x2 ID photo', $documents[0]['type']);
        $this->assertNotNull($row->photo_uploaded_at);
        $this->assertSame('%PDF-1.4 example', Crypt::decryptString($storage->get($documents[2]['path'])));
        $this->assertSame('Barangay Certificate of Fishing or Livelihood', $documents[2]['type']);
    }

    public function test_registration_data_is_not_collected_by_the_public_application(): void
    {
        Storage::fake('local');
        $payload = $this->application($this->association());
        $legacy = ['fishr' => 'CEB-01-A-2005-000001', 'rsbsa' => '00-00-00-000-000000'];
        $oldDocument = ['documents' => [$payload['documents'][0], UploadedFile::fake()->createWithContent('proof.pdf', '%PDF-1.4 example')],
            'document_types' => ['2x2 ID photo', 'FishR registration proof']];
        $this->postJson('/application', array_replace($payload, $oldDocument))->assertUnprocessable()->assertJsonValidationErrors('document_types.1');
        $this->postJson('/application', $payload + $legacy)->assertCreated();
        $row = DB::table('membership_applications')->sole();
        $this->assertNull($row->fishr_number);
        $this->assertNull($row->rsbsa_number);
        $details = json_decode(Crypt::decryptString($row->encrypted_details), true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('fishr', $details);
        $this->assertArrayNotHasKey('rsbsa', $details);
    }

    public function test_other_fishing_activity_requires_a_description_only_when_selected(): void
    {
        Storage::fake('local');
        $payload = $this->application($this->association());
        $this->postJson('/application', $payload + ['fishing_activity' => 'Other'])
            ->assertUnprocessable()->assertJsonValidationErrors('fishing_activity_other');
        $this->postJson('/application', $payload + ['fishing_activity' => 'Unsupported activity'])
            ->assertUnprocessable()->assertJsonValidationErrors('fishing_activity');
        $this->postJson('/application', $payload + ['fishing_activity_other' => 'Unselected activity'])->assertCreated();
        $row = DB::table('membership_applications')->sole();
        $details = json_decode(Crypt::decryptString($row->encrypted_details), true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('fishing_activity_other', $details);
    }

    public function test_rejects_an_unsupported_id_and_unmatched_document_metadata(): void
    {
        Storage::fake('local');
        $payload = $this->application($this->association());
        $payload['id_type'] = 'UMID';
        $this->postJson(route('public.application.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('id_type');
        $payload['id_type'] = "Voter's ID";
        $payload['documents'] = [UploadedFile::fake()->createWithContent('proof.pdf', '%PDF-1.4 example')];
        $this->postJson(route('public.application.store'), $payload)->assertUnprocessable();
        $this->assertDatabaseCount('membership_applications', 0);
    }

    public function test_upload_size_limits_apply_to_both_id_sides_and_supporting_files(): void
    {
        $disk = Storage::fake('local');
        $payload = $this->application($this->association());
        $payload['id_front'] = $payload['id_back'] = UploadedFile::fake()->create('id.png', 5121, 'image/png');
        $payload['documents'][1] = UploadedFile::fake()->create('residence.pdf', 5121, 'application/pdf');
        $this->postJson('/application', $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['id_front', 'id_back', 'documents.1']);
        $this->assertSame([], $disk->allFiles());
        $this->assertDatabaseCount('membership_applications', 0);
    }

    public function test_partial_storage_failure_removes_already_written_documents(): void
    {
        config(['filesystems.private_uploads' => 'r2']);
        $storage = Storage::fake('r2');
        $failingDisk = \Mockery::mock(FilesystemAdapter::class);
        $failingDisk->shouldReceive('put')->once()->ordered()->andReturnUsing($storage->put(...));
        $failingDisk->shouldReceive('put')->once()->ordered()->andReturnFalse();
        $failingDisk->shouldReceive('deleteDirectory')->once()->andReturnUsing($storage->deleteDirectory(...));
        Storage::set('r2', $failingDisk);

        $payload = $this->application($this->association());
        $this->postJson(route('public.application.store'), $payload)->assertInternalServerError();
        $this->assertDatabaseCount('membership_applications', 0);
        $this->assertSame([], $storage->allFiles());
    }

    public function test_all_applicant_details_are_preserved_in_the_encrypted_database_record(): void
    {
        Storage::fake('local');
        $association = $this->association();
        $payload = array_merge($this->application($association), [
            'id_type' => "Driver's license", 'middle_name' => 'Santos', 'suffix' => 'Jr',
            'email' => 'maria@example.test', 'fishing_activity' => 'Other',
            'fishing_activity_other' => 'Seaweed farming', 'reason' => 'To join the association',
        ]);

        $this->postJson(route('public.application.store'), $payload)->assertCreated();

        $row = DB::table('membership_applications')->first();
        $details = json_decode(Crypt::decryptString($row->encrypted_details), true, 512, JSON_THROW_ON_ERROR);
        foreach ($payload as $field => $value) {
            if (! in_array($field, ['privacy_accepted', 'documents', 'document_types', 'id_front', 'id_back'], true)) {
                $this->assertSame($value, $details[$field], "Missing or changed field: {$field}");
            }
        }
        $this->assertNotEmpty($details['privacy_accepted_at']);
        $this->assertSame($association, $row->association_id);
        $this->assertStringNotContainsString('maria@example.test', $row->encrypted_details);
    }

    public function test_email_is_required_and_closed_associations_cannot_receive_applications(): void
    {
        Storage::fake('local');
        $association = $this->association();
        $payload = $this->application($association);
        unset($payload['email']);
        $this->postJson(route('public.application.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('email');

        $payload['email'] = 'maria@example.test';
        DB::table('associations')->where('id', $association)->update(['membership_applications_open' => false]);
        $this->postJson(route('public.application.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('association_id');
        $this->assertDatabaseCount('membership_applications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_duplicate_email_for_an_association_is_rejected(): void
    {
        config(['filesystems.private_uploads' => 'r2']);
        $storage = Storage::fake('r2');
        $payload = $this->application($this->association());
        $this->postJson(route('public.application.store'), $payload)->assertCreated();
        $retryDisk = \Mockery::mock(FilesystemAdapter::class);
        $retryDisk->shouldNotReceive('put');
        Storage::set('r2', $retryDisk);
        $payload['email'] = 'MARIA@example.test';
        $this->withSession(MembershipEmailFixture::application($payload['association_id'], 'maria@example.test'));
        $this->postJson(route('public.application.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('membership_applications', 1);
        $this->assertCount(count($payload['documents']) + 1, $storage->allFiles());
    }

    public function test_review_table_is_available_after_the_base_migration(): void
    {
        Storage::fake('local');
        $this->postJson(route('public.application.store'), $this->application($this->association()))->assertCreated();

        $this->assertDatabaseHas('migrations', [
            'migration' => '2026_12_01_000007_create_membership_applications_table',
        ]);

        $this->assertDatabaseCount('membership_applications', 1);
    }

    public function test_photo_is_required_and_must_be_an_image(): void
    {
        Storage::fake('local');
        $payload = $this->application($this->association());
        unset($payload['documents'], $payload['document_types']);
        $this->postJson(route('public.application.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('documents');
        $payload['documents'] = [UploadedFile::fake()->createWithContent('photo.pdf', '%PDF-1.4 example')];
        $payload['document_types'] = ['2x2 ID photo'];
        $this->postJson(route('public.application.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('documents');
        $this->assertDatabaseCount('membership_applications', 0);
    }

    public function test_tracking_requires_the_complete_private_number_and_daily_numbers_are_unique(): void
    {
        Storage::fake('local');
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 7)->setTime(10, 0));
        $association = $this->association();
        $payload = $this->application($association);
        $first = $this->postJson(route('public.application.store'), $payload)->assertCreated();
        $first->assertJsonPath('status', 'submitted')->assertJsonPath('association', 'Example Association');
        $this->assertSame('2026-12-07', Carbon::parse($first->json('submitted_at'))->setTimezone('Asia/Manila')->toDateString());
        $payload['email'] = 'second@example.test';
        $this->withSession(MembershipEmailFixture::application($association, $payload['email']));
        $this->postJson(route('public.application.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('application');
        $payload['first_name'] = 'Mila';
        $second = $this->postJson(route('public.application.store'), $payload)->assertCreated();
        $firstNumber = $first->json('tracking_number');
        $secondNumber = $second->json('tracking_number');
        $this->assertMatchesRegularExpression('/^AM-MS-20261207-000001-[A-F0-9]{32}$/', $firstNumber);
        $this->assertMatchesRegularExpression('/^AM-MS-20261207-000002-[A-F0-9]{32}$/', $secondNumber);
        $this->assertNotSame($firstNumber, $secondNumber);
        $first->assertJsonMissingPath('access_code');
        $row = DB::table('membership_applications')->where('tracking_number', 'AM-MS-20261207-000001')->first();
        $this->assertSame(Carbon::parse($row->submitted_at, config('app.timezone'))->timestamp, Carbon::parse($first->json('submitted_at'))->timestamp);
        $this->assertTrue(Hash::check(substr($firstNumber, -32), $row->tracking_access_hash));
        $this->assertStringNotContainsString(substr($firstNumber, -32), $row->tracking_access_hash);
        // Submission and tracking share the guest request budget.
        $this->travel(1)->minute();
        $wrongNumber = substr($firstNumber, 0, -1).(str_ends_with($firstNumber, '0') ? '1' : '0');
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $wrongNumber])
            ->assertUnprocessable()->assertJsonMissing(['first_name' => 'Maria']);
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $row->tracking_number])
            ->assertUnprocessable()->assertJsonMissing(['first_name' => 'Maria']);
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $firstNumber])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonMissingPath('details')->assertJsonMissingPath('documents')->assertJsonMissingPath('tracking_number')->assertJsonPath('status', 'submitted')->assertJsonPath('submitted_at', $first->json('submitted_at'))
            ->assertJsonMissingPath('tracking_access_hash');
        $this->travel(1)->day();
        $payload['email'] = 'third@example.test';
        $this->withSession(MembershipEmailFixture::application($association, $payload['email']));
        $payload['first_name'] = 'Maribel';
        $third = $this->postJson(route('public.application.store'), $payload)->assertCreated();
        $this->assertMatchesRegularExpression('/^AM-MS-20261208-000001-[A-F0-9]{32}$/', $third->json('tracking_number'));
    }
}
