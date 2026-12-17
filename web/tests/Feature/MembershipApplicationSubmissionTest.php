<?php

// Checks validation and encrypted storage of membership submissions.

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MembershipApplicationSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private function association(): int
    {
        // Create real parent records instead of disabling foreign keys inside a transaction.
        $region = DB::table('regions')->insertGetId(['name' => 'Example Region', 'psgc_code' => '0700000000']);
        $province = DB::table('provinces')->insertGetId(['region_id' => $region, 'name' => 'Example Province', 'psgc_code' => '0722000000']);
        $municipality = DB::table('municipalities')->insertGetId(['province_id' => $province, 'name' => 'Example Municipality', 'psgc_code' => '0722010000']);
        $barangay = DB::table('barangays')->insertGetId(['municipality_id' => $municipality, 'name' => 'Example Barangay', 'psgc_code' => '0722010001']);
        $user = User::factory()->create();

        return DB::table('associations')->insertGetId([
            'name' => 'Example Association', 'barangay_id' => $barangay, 'created_by' => $user->id,
            'coverage_from' => '2020-01-01', 'membership_applications_open' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function application(int $association): array
    {
        return [
            'association_id' => $association, 'id_type' => 'PhilSys ID',
            'first_name' => 'Maria', 'last_name' => 'Sample', 'birth_date' => '1990-01-20', 'sex' => 'Female',
            'mobile' => '09123456789', 'email' => 'maria@example.test', 'municipality' => 'Example', 'barangay' => 'Example',
            'address' => 'Example Street', 'livelihood' => 'Fishing', 'privacy_accepted' => '1',
            'documents' => [UploadedFile::fake()->createWithContent('photo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII='))],
            'document_types' => ['2x2 ID photo'],
        ];
    }

    public function test_submission_encrypts_details_and_supporting_document_for_later_review(): void
    {
        config(['filesystems.private_uploads' => 'r2']);
        $storage = Storage::fake('r2');
        $association = $this->association();
        $payload = $this->application($association);
        $payload['documents'][] = UploadedFile::fake()->createWithContent('proof.pdf', '%PDF-1.4 example');
        $payload['document_types'][] = 'FishR registration proof';

        $response = $this->postJson(route('public.application.store'), $payload)->assertCreated();
        $row = DB::table('membership_applications')->first();
        $this->assertSame($response->json('reference'), $row->reference);
        $this->assertSame('submitted', $row->status);
        $this->assertStringNotContainsString('Maria', $row->encrypted_details);
        $details = json_decode(Crypt::decryptString($row->encrypted_details), true);
        $this->assertSame('Maria', $details['first_name']);
        $documents = json_decode(Crypt::decryptString($row->encrypted_documents), true);
        $storage->assertExists($documents[0]['path']);
        $this->assertSame('2x2 ID photo', $documents[0]['type']);
        $this->assertNotNull($row->photo_uploaded_at);
        $this->assertSame('%PDF-1.4 example', Crypt::decryptString($storage->get($documents[1]['path'])));
        $this->assertSame('FishR registration proof', $documents[1]['type']);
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
        $payload['documents'][] = UploadedFile::fake()->createWithContent('proof.pdf', '%PDF-1.4 example');
        $payload['document_types'][] = 'FishR registration proof';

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
            'email' => 'maria@example.test', 'fishr' => 'CEB-01-A-2005-000001',
            'rsbsa' => '00-00-00-000-000000', 'fishing_activity' => 'Other',
            'fishing_activity_other' => 'Seaweed farming', 'reason' => 'To join the association',
        ]);

        $this->postJson(route('public.application.store'), $payload)->assertCreated();

        $row = DB::table('membership_applications')->first();
        $details = json_decode(Crypt::decryptString($row->encrypted_details), true, 512, JSON_THROW_ON_ERROR);
        foreach ($payload as $field => $value) {
            if (! in_array($field, ['privacy_accepted', 'documents', 'document_types'], true)) {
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
        config(['filesystems.private_uploads' => 'r2']);
        $storage = Storage::fake('r2');
        $payload = $this->application($this->association());
        $this->postJson(route('public.application.store'), $payload)->assertCreated();
        $payload['email'] = 'MARIA@example.test';
        $this->postJson(route('public.application.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('membership_applications', 1);
        $this->assertCount(1, $storage->allFiles());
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
