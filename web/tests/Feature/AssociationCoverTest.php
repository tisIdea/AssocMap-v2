<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\User;
use App\Services\AssociationCovers;
use App\Support\UuidRecord;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AssociationTestCase;
use Tests\Support\UuidFixtures;

class AssociationCoverTest extends AssociationTestCase
{
    private Association $association;

    private string $url;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->association = $this->existingAssociation(1);
        $this->url = route('associations.cover.update', $this->association);
        $this->path = 'association-covers/'.$this->association->id.'/cover.jpg';
    }

    public function test_staff_can_publish_replace_and_remove_a_cover_without_changing_the_description(): void
    {
        $this->association->forceFill(['description' => 'Fishing cooperative'])->save();
        $page = route('field-officer.associations.show', $this->association);
        $image = route('public.associations.cover', $this->association);
        $municipality = $this->association->barangay->municipality;
        $cards = route('public.application.associations', $municipality);
        $profile = route('public.application.profile', [$municipality, $this->association]);
        $this->get($cards)->assertOk()->assertSee($image.'?card=1');
        $this->get($image.'?card=1')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->get($cards)->assertDontSee($image);
        $this->get($image)->assertNotFound();
        $this->actingAs($this->officer)->get($page)->assertSee('Save cover photo');
        $this->post($this->url, ['cover' => UploadedFile::fake()->image('boat.png', 2000, 1000)])
            ->assertRedirect($page)->assertSessionHasNoErrors();
        $disk = Storage::disk('local');
        $first = $disk->get($this->path);
        $this->assertSame([1600, 800, IMAGETYPE_JPEG], array_slice(getimagesizefromstring($first), 0, 3));
        $this->get($page)->assertSee('Replace cover photo')->assertSee('Remove cover photo');
        $this->actingAs($this->admin)->post($this->url, ['cover' => UploadedFile::fake()->image('fish.jpg', 600, 300)])
            ->assertRedirect(route('admin.associations.show', $this->association));
        $this->assertNotSame($first, $disk->get($this->path));
        $this->assertSame([$this->path], $disk->allFiles('association-covers'));
        auth()->logout();
        Cache::flush();
        $this->get($cards)->assertOk()->assertSee($image.'?card=1')->assertSee('loading="lazy"', false);
        $this->get($profile)->assertOk()->assertSee($image);
        $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertContent($disk->get($this->path));
        $this->actingAs($this->officer)->delete($this->url)->assertRedirect($page);
        $disk->assertMissing($this->path);
        $this->get($cards)->assertDontSee($image);
        $this->get($profile)->assertDontSee($image);
        $this->get($image)->assertNotFound();
        $this->assertSame('Fishing cooperative', $this->association->fresh()->description);
        foreach (['uploaded' => $this->officer, 'replaced' => $this->admin, 'removed' => $this->officer] as $action => $user) {
            $this->assertDatabaseHas('audit_logs', [
                'event' => 'association.cover_'.$action, 'subject_id' => $this->association->id, 'actor_id' => $user->id,
            ]);
        }
    }

    public function test_only_current_profile_editors_can_change_their_own_association_cover(): void
    {
        $member = User::factory()->create();
        $membership = UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $this->association->id, 'user_id' => $member->id,
            'first_name' => 'Test', 'last_name' => 'Member', 'joined_on' => '2026-11-27',
        ]);
        $other = $this->existingAssociation(1, User::factory()->create(['staff_role' => 'field_officer']));
        $otherUrl = route('associations.cover.update', $other);
        $data = ['cover' => UploadedFile::fake()->image('cover.jpg')];
        $this->post($this->url, $data)->assertRedirect('/login');
        $this->actingAs($this->officer)->post($otherUrl, $data)->assertNotFound();
        $this->delete($otherUrl)->assertNotFound();
        $this->actingAs($member)->get('/association')->assertDontSee('Save cover photo');
        $this->post($this->url, $data)->assertForbidden();
        $this->delete($this->url)->assertForbidden();
        UuidFixtures::insert(DB::table('officer_terms'), [
            'association_id' => $this->association->id, 'membership_id' => $membership, 'position' => 'president',
            'starts_on' => '2026-11-27', 'ends_on' => '2026-11-29', 'appointed_by' => $this->admin->id,
        ]);
        $this->get('/association')->assertSee('Save cover photo');
        $this->post($otherUrl, $data)->assertNotFound();
        $page = route('member.associations.show', $this->association);
        $this->post($this->url, $data)->assertRedirect($page);
        $this->delete($this->url)->assertRedirect($page);
        $this->post($this->url, $data)->assertRedirect($page);
        $this->travel(1)->day();
        $this->get($page)->assertDontSee('Remove cover photo')->assertSee('Cover photo for');
        $this->post($this->url, $data)->assertForbidden();
        $this->delete($this->url)->assertForbidden();
        Storage::disk('local')->assertExists($this->path);
        $this->association->forceFill(['archived_at' => now()])->save();
        $this->get(route('public.associations.cover', $this->association))->assertNotFound();
        $this->actingAs($this->admin)->delete($this->url)->assertNotFound();
    }

    public function test_five_megabyte_boundary_and_invalid_images_preserve_the_prior_photo(): void
    {
        $this->actingAs($this->admin);
        $bytes = str_pad(UploadedFile::fake()->image('cover.jpg', 100, 50)->get(), 5 * 1024 * 1024, 'x');
        $this->post($this->url, ['cover' => UploadedFile::fake()->createWithContent('cover.jpg', $bytes)])
            ->assertSessionHasNoErrors();
        $before = Storage::disk('local')->get($this->path);
        $this->assertNotEmpty($before);
        $this->assertLessThan(10000, strlen($before));
        foreach ([
            UploadedFile::fake()->createWithContent('large.jpg', $bytes.'x'),
            UploadedFile::fake()->createWithContent('invalid.jpg', 'not an image'),
            UploadedFile::fake()->image('wrong.gif'),
        ] as $invalid) {
            $this->post($this->url, ['cover' => $invalid])->assertSessionHasErrors('cover');
        }
        $this->assertSame($before, Storage::disk('local')->get($this->path));
        $this->assertDatabaseMissing('audit_logs', ['event' => 'association.cover_replaced']);
    }

    public function test_listing_defers_storage_checks_and_caches_absent_covers(): void
    {
        $other = $this->existingAssociation(2);
        $ids = [$this->association->id, $other->id];
        $covers = app(AssociationCovers::class);
        $cards = route('public.application.associations', $this->association->barangay->municipality);
        Storage::shouldReceive('disk')->once()->with('local')->andReturnSelf();
        Storage::shouldReceive('fileExists')->once()->with($this->path)->andReturnFalse();
        $this->get($cards)->assertOk();
        $this->assertSame([null, null], array_values($covers->cachedAvailability($ids)));
        $this->assertFalse($covers->available($ids[0]));
        $this->assertFalse($covers->available($ids[0]));
        $this->assertSame([false, null], array_values($covers->cachedAvailability($ids)));
        $this->get($cards)->assertOk();
    }

    public function test_configured_private_disk_is_used_for_upload_replacement_and_removal(): void
    {
        $disk = Storage::fake('r2');
        config(['filesystems.private_uploads' => 'r2']);
        $this->actingAs($this->officer)->post($this->url, ['cover' => UploadedFile::fake()->image('fish.png')])
            ->assertSessionHasNoErrors();
        $first = $disk->get($this->path);
        $this->assertNotEmpty($first);
        $this->post($this->url, ['cover' => UploadedFile::fake()->image('net.jpg', 120, 80)])
            ->assertSessionHasNoErrors();
        $this->assertNotSame($first, $disk->get($this->path));
        Storage::disk('local')->assertMissing($this->path);
        $this->get(route('public.associations.cover', $this->association))->assertContent($disk->get($this->path));
        $this->delete($this->url)->assertSessionHasNoErrors();
        $disk->assertMissing($this->path);
    }

    public function test_failed_replacement_does_not_remove_the_old_cover_or_record_a_success(): void
    {
        $disk = Storage::disk('local');
        $this->actingAs($this->officer)->post($this->url, ['cover' => UploadedFile::fake()->image('first.jpg')])
            ->assertSessionHasNoErrors();
        $before = $disk->get($this->path);
        Storage::shouldReceive('disk')->once()->with('local')->andReturnSelf();
        Storage::shouldReceive('fileExists')->once()->with($this->path)->andReturnTrue();
        Storage::shouldReceive('put')->once()->andReturnFalse();
        Storage::shouldReceive('delete')->once()->with(\Mockery::pattern('/\.tmp$/'))->andReturnTrue();
        $this->post($this->url, ['cover' => UploadedFile::fake()->image('second.jpg')])
            ->assertSessionHasErrors('cover');
        $this->assertSame($before, $disk->get($this->path));
        $this->assertDatabaseMissing('audit_logs', ['event' => 'association.cover_replaced']);
    }
}
