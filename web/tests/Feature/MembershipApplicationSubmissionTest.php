<?php

// Checks validation and encrypted storage of membership submissions.

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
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
            'coverage_from' => '2020-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function application(int $association): array
    {
        return [
            'association_id' => $association, 'id_type' => 'PhilSys ID',
            'first_name' => 'Maria', 'last_name' => 'Sample', 'birth_date' => '1990-01-20', 'sex' => 'Female',
            'mobile' => '09123456789', 'municipality' => 'Example', 'barangay' => 'Example',
            'address' => 'Example Street', 'livelihood' => 'Fishing', 'privacy_accepted' => '1',
        ];
    }

    public function test_submission_encrypts_details_and_supporting_document_for_later_review(): void
    {
        Storage::fake('local');
        $association = $this->association();
        $payload = $this->application($association);
        $payload['documents'] = [UploadedFile::fake()->createWithContent('proof.pdf', '%PDF-1.4 example')];
        $payload['document_types'] = ['FishR registration proof'];

        $response = $this->postJson(route('public.application.store'), $payload)->assertCreated();
        $row = DB::table('membership_applications')->first();
        $this->assertSame($response->json('reference'), $row->reference);
        $this->assertSame('pending_review', $row->status);
        $this->assertStringNotContainsString('Maria', $row->encrypted_details);
        $details = json_decode(Crypt::decryptString($row->encrypted_details), true);
        $this->assertSame('Maria', $details['first_name']);
        $documents = json_decode(Crypt::decryptString($row->encrypted_documents), true);
        Storage::disk('local')->assertExists($documents[0]['path']);
        $this->assertSame('%PDF-1.4 example', Crypt::decryptString(Storage::disk('local')->get($documents[0]['path'])));
        $this->assertSame('FishR registration proof', $documents[0]['type']);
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
}
