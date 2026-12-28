<?php

// Checks validation and encrypted storage of membership submissions.

namespace Tests\Feature;

use App\Http\Controllers\AssociationDiscoveryController;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\NameSuffixSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\Support\PublicProjectSiteFixture;

class MembershipApplicationSubmissionTest extends TestCase
{
    use RefreshDatabase;
    use PublicProjectSiteFixture;

    private function association(): int
    {
        // Create real parent records instead of disabling foreign keys inside a transaction.
        $region = DB::table('regions')->insertGetId(['name' => 'Example Region', 'psgc_code' => '0700000000']);
        $province = DB::table('provinces')->insertGetId(['region_id' => $region, 'name' => 'Example Province', 'psgc_code' => '0722000000']);
        $municipality = DB::table('municipalities')->insertGetId(['province_id' => $province, 'name' => 'Example Municipality', 'psgc_code' => '0722010000', 'is_active' => true]);
        $barangay = DB::table('barangays')->insertGetId(['municipality_id' => $municipality, 'name' => 'Example Barangay', 'psgc_code' => '0722010001']);
        $user = User::factory()->create();

        $association = DB::table('associations')->insertGetId([
            'name' => 'Example Association', 'barangay_id' => $barangay, 'created_by' => $user->id,
            'coverage_from' => '2020-01-01', 'membership_applications_open' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->addPublicProjectSite($association, $barangay, $user->id);
        $this->post("/application/municipalities/{$municipality}/associations/{$association}/apply")->assertRedirect('/application/form');

        return $association;
    }

    private function application(int $association): array
    {
        $barangay = DB::table('associations')->where('id', $association)->value('barangay_id');
        $municipality = DB::table('barangays')->where('id', $barangay)->value('municipality_id');

        return [
            'association_id' => $association, 'id_type' => 'PhilSys ID',
            'first_name' => 'Maria', 'last_name' => 'Sample', 'birth_date' => '1990-01-20', 'sex' => 'Female',
            'mobile' => '09123456789', 'email' => 'maria@example.test', 'municipality_id' => $municipality, 'barangay_id' => $barangay,
            'address' => 'Example Street', 'livelihood' => 'Fishing', 'privacy_accepted' => '1',
            'id_front' => UploadedFile::fake()->createWithContent('front.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII=')),
            'id_back' => UploadedFile::fake()->createWithContent('back.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII=')),
            'documents' => [UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII=')), UploadedFile::fake()->createWithContent('residency.pdf', '%PDF-1.4 example')],
            'document_types' => ['2x2 ID photo', 'Residency / clearance'],
        ];
    }

    public function test_submission_is_rejected_if_the_last_public_pin_is_removed_after_starting(): void
    {
        Storage::fake('local');
        $association = $this->association();
        DB::table('project_sites')->whereIn('project_id', DB::table('projects')->where('association_id', $association)->select('id'))
            ->update(['published_at' => null, 'published_by' => null]);

        $this->postJson('/application', $this->application($association))
            ->assertUnprocessable()->assertJsonValidationErrors('application');
        $this->assertDatabaseCount('membership_applications', 0);
    }

    public function test_tracking_shows_only_the_applicant_facing_decline_reason(): void
    {
        Storage::fake('local');
        $receipt = $this->postJson('/application', $this->application($this->association()))->assertCreated();
        $tracking = ['tracking_number' => $receipt->json('tracking_number')];
        DB::table('membership_applications')->update([
            'status' => 'declined', 'decline_reason' => 'Private historical note',
        ]);
        $this->postJson(route('public.application.tracking.lookup'), $tracking)
            ->assertOk()->assertJsonPath('decline_reason', null)->assertDontSee('Private historical note');

        DB::table('membership_applications')->update(['applicant_decline_reason_code' => 'withdrew']);
        $this->postJson(route('public.application.tracking.lookup'), $tracking)
            ->assertOk()->assertJsonPath('decline_reason', 'Your request to withdraw the application was recorded.')
            ->assertDontSee('Private historical note');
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
        $back = collect($documents)->firstWhere('type', 'Valid ID: PhilSys ID (back)');
        $this->assertSame('valid-id-back.png', $back['name']);
        $this->assertSame(file_get_contents($payload['id_back']->getRealPath()), Crypt::decryptString(Storage::disk('local')->get($back['path'])));
    }

    public function test_physical_ids_require_both_sides_and_digital_id_uses_one_image(): void
    {
        Storage::fake('local');
        $payload = $this->application($this->association());
        unset($payload['id_back']);

        foreach (['PhilSys ID', "Driver's license", "Voter's ID"] as $type) {
            $payload['id_type'] = $type;
            $this->postJson('/application', $payload)->assertUnprocessable()->assertJsonValidationErrors('id_back');
        }
        $invalidBack = $payload + ['id_back' => UploadedFile::fake()->createWithContent('back.pdf', '%PDF-1.4 example')];
        $this->postJson('/application', $invalidBack)->assertUnprocessable()->assertJsonValidationErrors('id_back');
        $this->assertDatabaseCount('membership_applications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $payload['id_type'] = 'ePhilID';
        $this->postJson('/application', $payload)->assertCreated();
    }

    public function test_applicants_must_be_at_least_eighteen_in_manila_and_select_a_recognized_sex(): void
    {
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-12-16 16:01:00', 'UTC'));
        $payload = $this->application($this->association());
        $this->postJson('/application', array_replace($payload, ['birth_date' => '2008-12-18', 'sex' => 'Invalid']))
            ->assertUnprocessable()->assertJsonValidationErrors(['birth_date', 'sex']);
        $this->assertDatabaseCount('membership_applications', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->postJson('/application', array_replace($payload, ['birth_date' => '2008-12-17']))->assertCreated();
    }

    public function test_seeded_and_custom_suffixes_are_validated_and_saved_for_review(): void
    {
        Storage::fake('local');
        $this->seed(NameSuffixSeeder::class);
        $suffixId = DB::table('name_suffixes')->where('label', 'Jr.')->value('id');
        $this->assertTrue(Str::isUuid($suffixId));
        $this->seed(NameSuffixSeeder::class);
        $this->assertSame($suffixId, DB::table('name_suffixes')->where('label', 'Jr.')->value('id'));
        $this->assertDatabaseCount('name_suffixes', 6);

        $payload = $this->application($this->association());
        $this->get('/application/form')->assertOk()->assertSee('Jr.')->assertSee('Other')->assertSee('Select sex');
        $this->postJson('/application', $payload + ['suffix' => 'Invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('suffix');
        $this->postJson('/application', $payload + ['suffix' => 'other', 'suffix_other' => '  '])
            ->assertUnprocessable()->assertJsonValidationErrors('suffix_other');
        $this->postJson('/application', $payload + ['suffix' => 'Jr.', 'suffix_other' => 'Ignored'])->assertCreated();
        $this->postJson('/application', array_replace($payload, [
            'email' => 'custom@example.test', 'suffix' => 'other', 'suffix_other' => 'VI',
        ]))->assertCreated();

        $standard = DB::table('membership_applications')->where('contact_email', $payload['email'])->first();
        $custom = DB::table('membership_applications')->where('contact_email', 'custom@example.test')->first();
        $this->assertSame($suffixId, $standard->name_suffix_id);
        $this->assertNull($custom->name_suffix_id);
        $this->assertSame('Jr.', json_decode(Crypt::decryptString($standard->encrypted_details), true)['suffix']);
        $this->assertSame('VI', json_decode(Crypt::decryptString($custom->encrypted_details), true)['suffix']);
    }

    public function test_suffix_migration_preserves_existing_applications(): void
    {
        Storage::fake('local');
        $this->postJson('/application', $this->application($this->association()))->assertCreated();
        $before = DB::table('membership_applications')->first();
        $migration = require database_path('migrations/2026_12_17_000001_add_name_suffixes_to_membership_applications.php');
        $migration->down();
        $migration->up();
        $after = DB::table('membership_applications')->first();

        $this->assertSame($before->id, $after->id);
        $this->assertSame($before->reference, $after->reference);
        $this->assertSame($before->encrypted_details, $after->encrypted_details);
        $this->assertNull($after->name_suffix_id);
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
        $this->postJson('/associations/999/membership-applications', $payload)->assertUnprocessable()->assertJsonValidationErrors('association_id');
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

    public function test_submission_encrypts_details_and_supporting_document_for_later_review(): void
    {
        Storage::fake('local');
        $association = $this->association();
        $payload = $this->application($association);
        $payload['documents'][] = UploadedFile::fake()->createWithContent('proof.pdf', '%PDF-1.4 example');
        $payload['document_types'][] = 'Barangay Certificate of Fishing or Livelihood';

        $response = $this->postJson(route('public.application.store'), $payload)->assertCreated();
        $row = DB::table('membership_applications')->first();
        $this->assertSame($response->json('reference'), $row->reference);
        $this->assertSame('submitted', $row->status);
        // Public applications record a stable subject without applicant details.
        $this->assertDatabaseHas('audit_logs', ['event' => 'membership.application_submitted', 'subject_id' => (string) $row->id, 'actor_id' => null, 'old_values' => null, 'new_values' => null]);
        $this->assertStringNotContainsString('Maria', $row->encrypted_details);
        $details = json_decode(Crypt::decryptString($row->encrypted_details), true);
        $this->assertSame('Maria', $details['first_name']);
        $documents = json_decode(Crypt::decryptString($row->encrypted_documents), true);
        Storage::disk('local')->assertExists($documents[0]['path']);
        $this->assertSame('2x2 ID photo', $documents[0]['type']);
        $this->assertNotNull($row->photo_uploaded_at);
        $this->assertSame('%PDF-1.4 example', Crypt::decryptString(Storage::disk('local')->get($documents[2]['path'])));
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

    public function test_all_applicant_details_are_preserved_in_the_encrypted_database_record(): void
    {
        Storage::fake('local');
        $this->seed(NameSuffixSeeder::class);
        $association = $this->association();
        $payload = array_merge($this->application($association), [
            'id_type' => "Driver's license", 'middle_name' => 'Santos', 'suffix' => 'Jr.',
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
    }

    public function test_duplicate_email_for_an_association_is_rejected(): void
    {
        Storage::fake('local');
        $payload = $this->application($this->association());
        $this->postJson(route('public.application.store'), $payload)->assertCreated();
        $payload['email'] = 'MARIA@example.test';
        $this->postJson(route('public.application.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('membership_applications', 1);
    }

    public function test_base_migration_preserves_an_existing_review_table(): void
    {
        Storage::fake('local');
        $this->postJson(route('public.application.store'), $this->application($this->association()))->assertCreated();

        $migration = require database_path('migrations/2026_12_07_000001_create_membership_applications_table.php');
        $migration->up();
        $migration->down();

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
        $wrongNumber = substr($firstNumber, 0, -1).(str_ends_with($firstNumber, '0') ? '1' : '0');
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $wrongNumber])
            ->assertUnprocessable()->assertJsonMissing(['first_name' => 'Maria']);
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $row->tracking_number])
            ->assertUnprocessable()->assertJsonMissing(['first_name' => 'Maria']);
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => $firstNumber])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('details.first_name', 'Maria')->assertJsonPath('status', 'submitted')->assertJsonPath('submitted_at', $first->json('submitted_at'))
            ->assertJsonMissingPath('tracking_access_hash');
        $this->travel(1)->day();
        $payload['email'] = 'third@example.test';
        $third = $this->postJson(route('public.application.store'), $payload)->assertCreated();
        $this->assertMatchesRegularExpression('/^AM-MS-20261208-000001-[A-F0-9]{32}$/', $third->json('tracking_number'));
    }
}
