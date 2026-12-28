<?php

namespace Tests\Feature;

use App\Services\AssociationMeetings;
use App\Services\MembershipApplications;
use Database\Seeders\TestAssociationSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssociationTestCase;
use Tests\Support\PublicProjectSiteFixture;

class AssociationDiscoveryTest extends AssociationTestCase
{
    use PublicProjectSiteFixture;

    public function test_meetings_do_not_close_application_intake(): void
    {
        $association = $this->existingAssociation(1);
        $municipality = $association->barangay->municipality_id;
        DB::table('municipalities')->where('id', $municipality)->update(['is_active' => true]);
        $association->forceFill(['membership_applications_open' => true])->save();
        $this->addPublicProjectSite($association->id, $this->barangayId, $this->officer->id);
        foreach ([['2026-12-18 09:00', false], ['2026-12-20 09:00', true]] as [$start, $qualifies]) {
            DB::table('association_meetings')->insert([
                'association_id' => $association->id, 'title' => 'Test meeting',
                'starts_at' => AssociationMeetings::databaseInstant(Carbon::parse($start, 'Asia/Manila')),
                'qualifies_for_membership' => $qualifies, 'recorded_by' => $this->admin->id,
            ]);
        }
        $start = route('public.application.start', [$municipality, $association]);
        $browse = route('public.application.associations', $municipality);

        $this->travelTo(Carbon::parse('2026-12-19 16:59:59', 'Asia/Manila'));
        $this->post($start)->assertRedirect(route('public.application.form'));
        $this->get($browse)->assertOk()->assertSee('Accepting applications');

        $this->travelTo(Carbon::parse('2026-12-19 17:00:00', 'Asia/Manila'));
        $this->post($start)->assertRedirect(route('public.application.form'));
        $this->travelTo(Carbon::parse('2026-12-20 10:00:00', 'Asia/Manila'));
        $this->post($start)->assertRedirect(route('public.application.form'));
        $this->get($browse)->assertOk()->assertSee('Accepting applications');
        $association->forceFill(['membership_applications_open' => false])->save();
        $this->post($start)->assertForbidden();
        $this->get($browse)->assertOk()->assertSee('Not accepting applications');
        $this->get(route('public.application.form'))->assertRedirect(route('public.application'));
        $this->expectException(ValidationException::class);
        app(MembershipApplications::class)->submit((string) $association->id, []);
    }

    public function test_public_discovery_requires_at_least_one_project_with_an_eligible_pin(): void
    {
        $association = $this->existingAssociation(1);
        $municipality = $association->barangay->municipality_id;
        DB::table('municipalities')->where('id', $municipality)->update(['is_active' => true]);
        $association->forceFill(['membership_applications_open' => true])->save();
        $first = $this->addPublicProjectSite($association->id, $this->barangayId, $this->officer->id);
        $second = $this->addPublicProjectSite($association->id, $this->barangayId, $this->officer->id);
        $browse = route('public.application.associations', $municipality);
        $start = route('public.application.start', [$municipality, $association]);

        $firstProject = DB::table('project_sites')->where('id', $first)->value('project_id');
        DB::table('projects')->where('id', $firstProject)->update(['implementation_status' => 'Cancelled']);
        $this->get($browse)->assertOk()->assertSee($association->name);
        $this->post($start)->assertRedirect(route('public.application.form'));

        DB::table('project_sites')->where('id', $second)->update(['published_at' => null, 'published_by' => null]);
        $this->get($browse)->assertOk()->assertDontSee($association->name);
        $this->post($start)->assertNotFound();
        $this->get(route('public.application.form'))->assertRedirect(route('public.application'));
    }

    public function test_public_map_uses_the_shared_navigation(): void
    {
        $response = $this->get(route('public.map'))->assertOk()
            ->assertSee('data-public-navbar', false)
            ->assertSee('data-map-feed', false)
            ->assertDontSee('map-app-header', false);
        $this->assertMatchesRegularExpression('/aria-current="page"\s*>Project Map</', $response->getContent());
    }

    public function test_public_map_association_details_respect_application_availability(): void
    {
        $association = $this->existingAssociation(1);
        DB::table('municipalities')->where('id', $association->barangay->municipality_id)->update(['is_active' => true]);
        $association->forceFill(['description' => 'Community aquaculture'])->save();
        $url = route('public.map.association', $association);
        $site = $this->addPublicProjectSite($association->id, $this->barangayId, $this->officer->id);
        DB::table('project_sites')->where('id', $site)->update(['published_at' => null, 'published_by' => null]);
        $this->get($url)->assertNotFound();
        DB::table('project_sites')->where('id', $site)->update(['published_at' => now(), 'published_by' => $this->officer->id]);

        $this->get($url)->assertOk()->assertSee('Community aquaculture')->assertSee('Assigned Officer')
            ->assertSee('Not accepting applications')->assertSee('disabled', false);
        $this->post(route('public.application.start', [$association->barangay->municipality_id, $association]))->assertForbidden();
        $association->forceFill(['membership_applications_open' => true])->save();
        $this->get($url)->assertOk()->assertSee('Accepting applications')->assertDontSee('disabled', false);
        DB::table('municipalities')->where('id', $association->barangay->municipality_id)->update(['is_active' => false]);
        $this->get($url)->assertOk()->assertSee('Applications unavailable in this municipality')->assertSee('disabled', false);
        $association->forceFill(['archived_at' => now()])->save();
        $this->get($url)->assertNotFound();
    }

    public function test_test_seed_can_be_repeated_without_changing_existing_associations(): void
    {
        $association = $this->existingAssociation(1);
        $this->seed(TestAssociationSeeder::class);
        $this->seed(TestAssociationSeeder::class);

        $this->assertDatabaseCount('associations', 2);
        $this->assertFalse((bool) $association->fresh()->membership_applications_open);
        $this->assertDatabaseHas('associations', ['name' => 'TEST Aquaculture Association', 'membership_applications_open' => true]);
        $this->get('/application')->assertOk()->assertSee('TEST Municipality');
    }

    public function test_only_admin_approved_project_photos_are_public(): void
    {
        Storage::fake('local');
        $municipality = DB::table('barangays')->where('id', $this->barangayId)->value('municipality_id');
        DB::table('municipalities')->where('id', $municipality)->update(['is_active' => true]);
        $association = $this->existingAssociation(1);
        $project = $association->projects()->forceCreate([
            'project_code' => 'TEST-PHOTO', 'project_name' => 'Test project', 'created_by' => $this->admin->id,
        ]);
        $this->addPublicProjectSite($association->id, $this->barangayId, $this->officer->id);
        $adminPhotos = route('admin.projects.photos.index', $project);
        $image = UploadedFile::fake()->createWithContent('test.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/a9sAAAAASUVORK5CYII='));
        $this->actingAs($this->officer)->post($adminPhotos, ['photo' => $image, 'caption' => 'Test project picture'])->assertForbidden();
        $this->actingAs($this->admin)->from($adminPhotos)->post($adminPhotos, ['photo' => $image, 'caption' => 'Test project picture'])->assertRedirect($adminPhotos);
        $photo = DB::table('project_photos')->sole();
        // Private uploads and publication transitions have distinct audit events.
        $this->assertDatabaseHas('audit_logs', ['event' => 'project.photo_uploaded', 'subject_id' => (string) $photo->id, 'outcome' => 'success', 'new_values' => null]);
        $publicPhoto = route('public.application.photo', $photo->id);
        $profile = route('public.application.profile', [$municipality, $association]);

        $this->get($publicPhoto)->assertNotFound();
        $this->get($profile)->assertOk()->assertDontSee('Test project picture');
        $this->get(route('public.map.association', $association))->assertOk()->assertDontSee('Test project picture');
        $this->patch($adminPhotos.'/'.$photo->id, ['published' => '1'])->assertRedirect();
        $this->patch($adminPhotos.'/'.$photo->id, ['published' => '1'])->assertRedirect();
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'project.photo_visibility_changed')->where('subject_id', (string) $photo->id)->count());
        $this->get($publicPhoto)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get($profile)->assertOk()->assertSee('Test project picture')->assertSee($publicPhoto);
        $this->get(route('public.map.association', $association))->assertOk()->assertSee('Test project picture')->assertSee($publicPhoto);
        $this->get(route('public.application.associations', $municipality))->assertOk()->assertSee($publicPhoto);
        $this->patch($adminPhotos.'/'.$photo->id, ['published' => '0'])->assertRedirect();
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'project.photo_visibility_changed')->where('subject_id', (string) $photo->id)->count());
        $this->get($publicPhoto)->assertNotFound();

        if (DB::getDriverName() === 'sqlite') {
            // Force an audit insert failure to verify the photo row and new upload are rolled back.
            $files = Storage::disk('local')->allFiles('project-photos');
            DB::statement("CREATE TRIGGER reject_photo_audit BEFORE INSERT ON audit_logs WHEN NEW.event = 'project.photo_uploaded' BEGIN SELECT RAISE(ABORT, 'Simulated audit failure'); END");
            $this->post($adminPhotos, ['photo' => $image, 'caption' => 'Another photo'])->assertStatus(500);
            $this->assertDatabaseCount('project_photos', 1);
            $this->assertSame($files, Storage::disk('local')->allFiles('project-photos'));
        }
    }

    public function test_applicant_selects_a_municipality_then_reviews_an_association_before_applying(): void
    {
        $municipality = DB::table('barangays')->where('id', $this->barangayId)->value('municipality_id');
        DB::table('municipalities')->where('id', $municipality)->update(['is_active' => true]);
        $association = $this->existingAssociation(1);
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
        foreach ([$association, $closed, $archived, $outside] as $record) {
            $this->addPublicProjectSite($record->id, $record->barangay_id, $this->officer->id);
        }
        $browse = "/application/municipalities/{$municipality}";
        $profile = $browse."/associations/{$association->id}";

        $this->get('/application')->assertOk()->assertSee('Select your municipality')->assertSee('Test Municipality')
            ->assertSee('Before you begin')->assertSee('aria-labelledby="prepare-heading"', false)
            ->assertSee('Prepare front and back photos of a PhilSys card')
            ->assertSee('11-digit Philippine mobile starting with 09')
            ->assertSee('A 2×2 portrait (white background, taken within six months)')
            ->assertDontSee('File limits.')->assertDontSee('If you have no current livelihood or fishing experience, say so.')
            ->assertSee('data-application-next-open', false)->assertSee('id="application-next-dialog"', false)
            ->assertDontSee('data-application-step=', false);
        $this->get('/application/municipalities?municipality='.$municipality)->assertRedirect($browse);
        $this->get($browse)->assertOk()->assertSee('Before you begin')->assertSee('Know the association’s name?')
            ->assertSee('data-application-next-open', false)
            ->assertSee($association->name)->assertSee($closed->name)
            ->assertDontSee($archived->name)->assertDontSee($outside->name);
        $this->get($browse."/associations/{$outside->id}")->assertNotFound();
        $this->get($profile)->assertOk()->assertSee('Before you begin')->assertSee('Applications are closed here.')
            ->assertSee('data-application-next-open', false)
            ->assertSee('TEST aquaculture association')->assertSee('Assigned Officer')
            ->assertSee('Not accepting applications');
        $this->get($profile.'/map')->assertOk()->assertSee(route('public.project-sites', ['association' => $association->id]));
        $this->get($browse."/associations/{$outside->id}/map")->assertNotFound();
        $this->post($profile.'/apply')->assertForbidden();
        $this->get('/application/form')->assertRedirect('/application');
        $association->forceFill(['membership_applications_open' => true])->save();
        $this->get($profile)->assertOk()->assertSee('A PhilSys card, Philippine driver’s license, or voter’s ID needs both sides.');
        $this->post($profile.'/apply')->assertRedirect('/application/form');
        $this->get('/application/form')->assertOk()->assertSee('You are applying to')->assertSee($association->name)
            ->assertSee('Step 4 of 7')->assertSee('Test Barangay')->assertSee('Change association')
            ->assertSee('Before you begin')->assertSee('Physical National ID (PhilSys)')
            ->assertSee('Check that your name, including any middle name or suffix, and your birth date and sex match your ID.')
            ->assertSee('Use an 11-digit Philippine mobile number starting with')
            ->assertSee('taken within the last six months against a white background.')
            ->assertSee('Your ID images are already included.')->assertSee('Copy the full tracking number from your receipt')
            ->assertDontSee('If you have no current livelihood or fishing experience, say so.')
            ->assertSee('data-application-help-step="4"', false)->assertSee('data-application-help-step="7"  hidden', false)
            ->assertSee('Application guide')->assertDontSee('SAAD assistance requires a separate assessment.')
            ->assertDontSee('FishR registration proof')->assertDontSee('RSBSA reference number');

        DB::table('municipalities')->where('id', $municipality)->update(['is_active' => false]);
        $this->get($browse)->assertNotFound();
        $this->get('/application/form')->assertRedirect('/application');
    }
}
