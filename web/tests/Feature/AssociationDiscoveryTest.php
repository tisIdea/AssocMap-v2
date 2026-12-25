<?php

namespace Tests\Feature;

use App\Models\Commodity;
use App\Models\ProjectPhoto;
use App\Models\User;
use App\Support\UuidRecord;
use Database\Seeders\TestAreaSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AssociationTestCase;
use Tests\Support\UuidFixtures;

class AssociationDiscoveryTest extends AssociationTestCase
{
    public function test_test_area_seed_can_be_repeated_without_changing_existing_associations(): void
    {
        $association = $this->existingAssociation(1);
        $this->seed(TestAreaSeeder::class);
        $this->seed(TestAreaSeeder::class);

        $this->assertDatabaseCount('associations', 1);
        $this->assertFalse((bool) $association->fresh()->membership_applications_open);
        $municipality = DB::table('municipalities')->where('psgc_code', '9999999990')->sole();
        $this->assertSame('Cebu City', $municipality->name);
        $this->assertDatabaseHas('barangays', ['psgc_code' => '9999999991', 'name' => 'Kani', 'municipality_id' => $municipality->id]);
    }

    public function test_admin_photo_approval_does_not_publish_a_project_without_an_eligible_site(): void
    {
        Storage::fake('local');
        $municipality = DB::table('barangays')->where('id', $this->barangayId)->value('municipality_id');
        $association = $this->existingAssociation(1);
        $project = $association->projects()->forceCreate([
            'project_code' => 'TEST-PHOTO', 'project_name' => 'Test project', 'created_by' => $this->admin->id,
            'commodity_id' => Commodity::query()->create(['name' => 'Synthetic photo commodity'])->id,
            'production_system' => 'Cage culture',
        ]);
        $adminPhotos = route('admin.projects.photos.index', $project);
        $image = UploadedFile::fake()->createWithContent('test.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII='));
        $this->actingAs($this->officer)->post($adminPhotos, ['photo' => $image, 'caption' => 'Test project picture'])->assertForbidden();
        $this->actingAs($this->admin)->from($adminPhotos)->post($adminPhotos, ['photo' => $image, 'caption' => 'Test project picture'])->assertForbidden();
        $this->assertDatabaseMissing('project_photos', ['project_id' => $project->id]);
        ProjectPhoto::query()->forceCreate([
            'project_id' => $project->id, 'uploaded_by' => $this->admin->id, 'caption' => 'Test project picture',
            'path' => $image->store('project-photos', 'local'),
        ]);
        $photo = DB::table('project_photos')->where('project_id', $project->id)->sole();
        $publicPhoto = route('public.map.photo', $photo->id);
        $profile = route('public.application.profile', [$municipality, $association]);

        $this->get($publicPhoto)->assertNotFound();
        $this->get($profile)->assertOk()->assertDontSee('Test project picture');
        $this->patch($adminPhotos.'/'.$photo->id, ['published' => '1'])->assertForbidden();
        DB::table('project_photos')->where('id', $photo->id)->update(['published_at' => now()]);
        $this->get($publicPhoto)->assertNotFound();
        $this->get($profile)->assertOk()->assertDontSee('Test project picture')->assertDontSee('Test project');
        $this->get(route('public.application.associations', $municipality))->assertOk()->assertDontSee($publicPhoto);
        $this->patch($adminPhotos.'/'.$photo->id, ['published' => '0'])->assertForbidden();
        $this->get($publicPhoto)->assertNotFound();
    }

    public function test_applicant_selects_a_municipality_then_reviews_an_association_before_applying(): void
    {
        $municipality = DB::table('barangays')->where('id', $this->barangayId)->value('municipality_id');
        $association = $this->existingAssociation(1);
        $this->assertFalse((bool) $association->membership_applications_open);
        $association->forceFill(['description' => 'TEST aquaculture association'])->save();
        $closed = $this->existingAssociation(2);
        $archived = $this->existingAssociation(3);
        $archived->forceFill(['archived_at' => now()])->save();
        $province = DB::table('municipalities')->where('id', $municipality)->value('province_id');
        $otherMunicipality = DB::table('municipalities')->insertGetId([
            'province_id' => $province, 'name' => 'Another Municipality', 'psgc_code' => '0702202000', 'is_active' => true,
        ]);
        $outsideBarangay = DB::table('barangays')->insertGetId([
            'municipality_id' => $otherMunicipality, 'name' => 'Another Barangay', 'psgc_code' => '0702202001',
        ]);
        $outside = $this->existingAssociation(4);
        $outside->forceFill(['barangay_id' => $outsideBarangay])->save();
        $browse = "/application/municipalities/{$municipality}";
        $profile = $browse."/associations/{$association->id}";

        $this->get('/application')->assertOk()->assertSee('Select your municipality')->assertSee('Test Municipality')
            ->assertSee('Before you begin')
            ->assertDontSee('data-id-capture', false);
        $this->get('/application/municipalities?municipality='.$municipality)->assertRedirect($browse);
        $this->get($browse)->assertOk()->assertSee($association->name)->assertSee($closed->name)
            ->assertDontSee($archived->name)->assertDontSee($outside->name);
        $this->get($browse."/associations/{$outside->id}")->assertNotFound();
        $this->get($profile)->assertOk()->assertSee('TEST aquaculture association')->assertSee('Assigned Officer')
            ->assertSee('Not accepting applications');
        $this->post($profile.'/apply')->assertForbidden();
        $this->get('/application/form')->assertRedirect('/application');
        $association->forceFill(['membership_applications_open' => true])->save();
        $this->post($profile.'/apply')->assertRedirect('/application/form');
        $this->get('/application/form')->assertOk()->assertSee('You are applying to')->assertSee($association->name)
            ->assertSee('Step 4 of 7')->assertSee('Test Barangay')->assertSee('Change association')
            ->assertSee('Before you begin')->assertSee('Physical National ID (PhilSys)')
            ->assertDontSee('FishR registration proof')->assertDontSee('RSBSA reference number');

        $association->forceFill(['archived_at' => now()])->save();
        $closed->forceFill(['archived_at' => now()])->save();
        DB::table('municipalities')->where('id', $municipality)->update(['is_active' => true]);
        $this->get('/application')->assertDontSee('Test Municipality');
        $this->get($browse)->assertNotFound();
        $this->get('/application/form')->assertRedirect('/application');
    }

    public function test_only_the_current_president_can_change_intake_for_their_association(): void
    {
        $association = $this->existingAssociation(1);
        $other = $this->existingAssociation(2);
        $route = route('membership-applications.open', $association);
        $this->patchJson($route, ['open' => true])->assertUnauthorized();
        foreach ([$this->admin, $this->officer] as $staff) {
            $this->actingAs($staff)->patchJson($route, ['open' => true])->assertForbidden();
        }

        foreach ([null, 'vice_president', 'secretary', 'treasurer', 'president'] as $position) {
            $user = User::factory()->create(['staff_role' => null]);
            $member = UuidRecord::insert(DB::table('memberships'), [
                'association_id' => $association->id, 'user_id' => $user->id,
                'first_name' => 'Test', 'last_name' => 'Officer', 'joined_on' => '2026-11-27',
            ]);
            if ($position !== null) {
                UuidFixtures::insert(DB::table('officer_terms'), [
                    'association_id' => $association->id, 'membership_id' => $member,
                    'position' => $position, 'starts_on' => '2026-11-27', 'appointed_by' => $this->admin->id,
                ]);
            }
            $this->actingAs($user);
            if ($position !== 'president') {
                $this->patchJson($route, ['open' => true])->assertForbidden();

                continue;
            }

            $this->assertFalse((bool) $association->fresh()->membership_applications_open);
            $this->patchJson(route('membership-applications.open', $other), ['open' => true])->assertNotFound();
            $this->patchJson($route, ['open' => true])->assertNoContent();
            $this->assertTrue((bool) $association->fresh()->membership_applications_open);
            $this->patchJson($route, ['open' => false])->assertNoContent();

            DB::table('officer_terms')->where('membership_id', $member)->update(['ends_on' => '2026-11-28']);
            $this->patchJson($route, ['open' => true])->assertForbidden();
        }

        $this->assertFalse((bool) $association->fresh()->membership_applications_open);
        $this->assertFalse((bool) $other->fresh()->membership_applications_open);
    }
}
