<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Support\AssociationEstablishmentTestCase;
use Tests\Support\UuidFixtures;

class AssociationRegistrationReferenceTest extends AssociationEstablishmentTestCase
{
    public function test_admin_creates_and_corrects_a_registration_reference_with_a_private_attachment(): void
    {
        $disk = Storage::fake('local');
        $preview = $this->preview($this->roster(), details: [
            'acronym' => '  NAG  ', 'registration_number' => '  0007-A/26  ',
        ]);

        $this->post('/admin/associations', [
            'draft' => $preview['token'],
            'selection' => $this->selectionPayload($preview['approved'], [], null),
            'registration_attachment' => $this->registrationPdf(),
        ])->assertRedirectContains('/admin/associations/')->assertSessionHasNoErrors();

        $association = Association::query()->sole();
        $reference = $association->registrationReference()->sole();
        $detail = route('admin.associations.show', $association);
        $update = route('admin.associations.registration-reference.update', $association);
        $download = route('admin.associations.registration-reference.download', $association);
        $this->assertSame('NAG', $association->acronym);
        $this->assertSame('0007-A/26', $reference->registration_number);
        $disk->assertExists($reference->attachment_path);
        $this->get($detail)->assertOk()->assertSee('NAG')->assertSee('0007-A/26')->assertSee('DOLE')
            ->assertSee('Assigned Officer')->assertSee('Recorded manually')->assertSee($download);
        $this->get($download)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/storage/'.$reference->attachment_path)->assertForbidden();

        $this->from($detail)->patch($update, ['issuing_agency' => 'DOLE', 'registration_number' => '0007-A/26'])
            ->assertRedirect($detail)->assertSessionHasNoErrors();
        $this->assertSame($reference->attachment_path, $reference->fresh()->attachment_path);

        $updated = ['issuing_agency' => 'CDA', 'registration_number' => '  0012-B/26  '];
        $this->from($detail)->patch($update, $updated + [
            'registration_attachment' => UploadedFile::fake()->image('replacement.png'),
        ])->assertRedirect($detail)->assertSessionHasNoErrors();
        $replacement = $reference->fresh();
        $this->assertSame('CDA', $replacement->issuing_agency);
        $this->assertSame('0012-B/26', $replacement->registration_number);
        $this->assertNotSame($reference->attachment_path, $replacement->attachment_path);
        $disk->assertExists($replacement->attachment_path);
        $disk->assertMissing($reference->attachment_path);
        $this->get($detail)->assertOk()->assertSee('replacement.png')->assertSee('0012-B/26');
        $this->get($download)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_admin_can_add_a_reference_to_an_existing_association_without_an_attachment(): void
    {
        $association = $this->existingAssociation(1);
        $another = $this->existingAssociation(2);
        $detail = route('admin.associations.show', $association);
        $update = route('admin.associations.registration-reference.update', $association);
        $otherUpdate = route('admin.associations.registration-reference.update', $another);
        $fields = ['issuing_agency' => 'SEC', 'registration_number' => '0001/AB'];

        $this->actingAs($this->admin)->get($detail)->assertOk()->assertSee('No registration reference recorded.');
        $this->get(route('admin.associations.registration-reference.download', $association))->assertNotFound();
        $this->patch($update, $fields)->assertRedirect($detail)->assertSessionHasNoErrors();
        $this->assertNull($association->registrationReference()->sole()->attachment_path);
        $this->from($detail)->patch($otherUpdate, $fields)->assertRedirect()->assertSessionHasErrors('registration_number');

        $this->assertDatabaseCount('association_registration_references', 1);
        try {
            DB::transaction(fn () => UuidFixtures::insert(DB::table('association_registration_references'), $fields + ['association_id' => $another->id]));
            $this->fail('The database accepted a duplicate agency and registration number.');
        } catch (UniqueConstraintViolationException) {
            $this->assertDatabaseCount('association_registration_references', 1);
        }
        $this->from($detail)->patch($otherUpdate, array_replace($fields, ['issuing_agency' => 'DOLE']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('association_registration_references', 2);
    }

    public function test_association_preview_requires_a_reference_and_matching_municipality_and_barangay(): void
    {
        $municipality = DB::table('municipalities')->insertGetId([
            'province_id' => DB::table('provinces')->value('id'), 'name' => 'Another Municipality', 'psgc_code' => '0702203000',
        ]);
        $create = route('admin.associations.create');
        $this->actingAs($this->admin)->from($create)->post('/admin/associations/preview', [
            'name' => 'Mismatched Association', 'municipality_id' => $municipality, 'barangay_id' => $this->barangayId,
            'field_officer_id' => $this->officer->id, 'members_csv' => $this->csv($this->roster()),
        ])->assertRedirect($create)->assertSessionHasErrors(['issuing_agency', 'registration_number', 'barangay_id']);
        $this->assertNothingEstablished();
    }

    public function test_invalid_oversized_and_failed_replacements_preserve_the_previous_reference_and_file(): void
    {
        $disk = Storage::fake('local');
        $association = $this->existingAssociation(1);
        $detail = route('admin.associations.show', $association);
        $update = route('admin.associations.registration-reference.update', $association);
        $download = route('admin.associations.registration-reference.download', $association);
        $fields = ['issuing_agency' => 'SEC', 'registration_number' => '0001-A'];
        $this->actingAs($this->admin)->patch($update, $fields + ['registration_attachment' => $this->registrationPdf()])
            ->assertRedirect($detail)->assertSessionHasNoErrors();
        $reference = $association->registrationReference()->sole();
        $newFields = ['issuing_agency' => 'CDA', 'registration_number' => '0002-B'];
        $plainText = UploadedFile::fake()->createWithContent('plain.txt', 'This is plain text.');
        foreach ([
            new UploadedFile($plainText->getPathname(), 'renamed.pdf', test: true),
            UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf'),
        ] as $invalid) {
            $this->from($detail)->patch($update, $newFields + ['registration_attachment' => $invalid])
                ->assertRedirect($detail)->assertSessionHasErrors('registration_attachment');
        }

        $proxy = Mockery::mock($disk);
        $proxy->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::partialMock()->shouldReceive('disk')->with('local')->andReturn($proxy);
        $this->from($detail)->patch($update, $newFields + ['registration_attachment' => $this->registrationPdf()])
            ->assertRedirect($detail)->assertSessionHasErrors('registration_attachment');

        $this->assertSame($reference->getAttributes(), $reference->fresh()->getAttributes());
        $disk->assertExists($reference->attachment_path);
        $this->get($download)->assertOk();
    }

    public function test_registration_reference_routes_require_an_active_system_administrator(): void
    {
        $association = $this->existingAssociation(1);
        $update = route('admin.associations.registration-reference.update', $association);
        $download = route('admin.associations.registration-reference.download', $association);
        $this->patch($update)->assertRedirect('/login');
        $this->get($download)->assertRedirect('/login');

        foreach ([$this->officer, User::factory()->create(), User::factory()->create(['staff_role' => 'system_admin', 'is_active' => false])] as $user) {
            $this->actingAs($user)->patch($update)->assertForbidden();
            $this->actingAs($user)->get($download)->assertForbidden();
        }
    }

    public function test_duplicate_reference_rolls_back_association_and_discards_its_new_upload(): void
    {
        $disk = Storage::fake('local');
        $existing = $this->existingAssociation(1);
        $this->actingAs($this->admin)->patch(route('admin.associations.registration-reference.update', $existing), [
            'issuing_agency' => 'DOLE', 'registration_number' => '0001/ABC',
        ])->assertSessionHasNoErrors();
        $preview = $this->preview($this->roster());

        $this->post('/admin/associations', [
            'draft' => $preview['token'],
            'selection' => $this->selectionPayload($preview['approved'], [], null),
            'registration_attachment' => $this->registrationPdf(),
        ])->assertUnprocessable()->assertSee('This registration number is already recorded for the issuing agency.');

        $this->assertDatabaseCount('association_registration_references', 1);
        $this->assertDatabaseCount('associations', 1);
        $this->assertDatabaseCount('field_assignments', 1);
        $this->assertDatabaseCount('memberships', 0);
        $this->assertSame([], $disk->allFiles());
    }

    private function registrationPdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('registration.pdf', "%PDF-1.4\n%%EOF\n");
    }
}
