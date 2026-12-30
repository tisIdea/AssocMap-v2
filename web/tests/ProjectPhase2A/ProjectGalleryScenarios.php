<?php

namespace Tests\ProjectPhase2A;

use App\Models\Barangay;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectFundingSource;
use App\Models\ProjectPhoto;
use App\Models\ProjectStatus;
use App\Models\ProjectUnit;
use App\Services\Project\ApprovalImport;
use App\Services\Project\ProjectGallery;
use App\Services\Project\Sites;
use App\Services\Project\Units;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait ProjectGalleryScenarios
{
    public function test_gallery_staff_manage_private_pins_and_preserve_operational_history(): void
    {
        $project = $this->approve();
        $this->actingAs($this->admin)->get(route('project-map.index'))->assertOk()->assertSee('+ Add Site');
        $this->get(route('project-map.index', ['mode' => 'add']))->assertOk()->assertSee('mapping-association')->assertSee($project->project_name);
        $this->actingAs($this->fo)->get(route('project-map.index', ['mode' => 'add', 'project' => $project]))
            ->assertOk()->assertSee('Use Current Location');
        $data = ['name' => 'North site', 'latitude' => 10.32, 'longitude' => 123.92, 'municipality_id' => $this->barangay->municipality_id,
            'barangay_id' => $this->barangay->id, 'operation_key' => (string) Str::uuid()];
        $base = $this->siteUrl($project);
        $this->actingAs($this->admin)->postJson($base, ['municipality_id' => 987654] + $data)->assertUnprocessable();
        $id = $this->postJson($base, $data)->assertCreated()->json('id');
        $this->postJson($base, $data)->assertCreated()->assertJsonPath('id', $id);
        $site = $project->sites()->sole();
        $data['same_site'] = true;
        $edit = route('projects.sites.correct', [$project, $site]);
        $archive = route('projects.sites.archive', [$project, $site]);
        $confirm = ['confirm' => 1];
        $this->actingAs($this->formerFo)->patchJson($edit, $data)->assertNotFound();
        $this->actingAs($this->fo)->patchJson($edit, ['name' => 'East site', 'latitude' => 10.4] + $data)->assertNoContent();
        self::assertSame('East site', $site->refresh()->name);
        self::assertSame(10.4, (float) $site->latitude);
        $this->get(route('project-map.locations.show', $id))->assertOk()->assertSee('Archive Site')->assertSee('Adding project photos');
        $this->patchJson("$base/$id/publication", ['published' => true, 'checked_on' => $this->today])->assertNoContent();
        $this->patchJson($edit, $data)->assertUnprocessable();
        $this->postJson($archive, $confirm)->assertUnprocessable();
        $this->patchJson("$base/$id/publication", ['published' => false])->assertNoContent();
        self::assertNull($site->refresh()->verified_on);
        $this->patchJson("$base/$id/publication", ['published' => true])->assertUnprocessable();
        $this->postJson($archive)->assertUnprocessable();
        foreach ([ProjectStatus::Suspended, ProjectStatus::Completed] as $status) {
            $project->forceFill(['workflow_status' => $status])->save();
            $this->postJson($archive, $confirm)->assertUnprocessable();
            $this->patchJson($edit, $data)->assertUnprocessable();
        }
        $project->forceFill(['workflow_status' => ProjectStatus::NotStarted])->save();
        $this->postJson($archive, $confirm)->assertNoContent();
        self::assertNotNull($site->refresh()->archived_at);
        $this->get(route('project-map.locations.show', $site))->assertNotFound();
        foreach (['site_archived', 'site_corrected'] as $action) {
            $this->assertDatabaseHas('project_audit_logs', ['record_id' => $id, 'action' => $action, 'actor_id' => $this->fo->id]);
        }
        $occupied = $this->pin($project);
        app(Units::class)->create($this->fo, $project, $occupied, 'Cage', 'cage');
        $this->actingAs($this->admin)->postJson(route('projects.sites.archive', [$project, $occupied]), $confirm)
            ->assertUnprocessable()->assertSee('units');
        $this->patchJson(route('projects.sites.correct', [$project, $occupied]), $data)->assertNoContent();
        self::assertSame(10.32, (float) $occupied->refresh()->latitude);
        $this->patchJson(route('projects.sites.correct', [$project, $occupied]), ['latitude' => 10.3, 'longitude' => 123.95] + $data)->assertNoContent();
        self::assertNull($occupied->refresh()->archived_at);
    }

    public function test_site_http_location_correction_keeps_the_same_operational_site_and_requires_republication(): void
    {
        $project = $this->approve();
        $unit = ProjectUnit::findOrFail($this->verifySiteAndInspectCage($project));
        $site = $project->sites()->sole();
        $this->legacyInstallation($project, $site, $this->yesterday, $this->today);
        $installations = $site->installations()->orderBy('id')->pluck('id')->all();
        self::assertCount(2, $installations);
        $inspection = $unit->inspections()->sole();
        $cycle = $this->cycle($project, $unit, 1, ProjectFundingSource::Saad, 30);
        $this->post(route('projects.photos.store', $project), ['photo' => UploadedFile::fake()->image('original.png')],
            ['Accept' => 'application/json'])->assertCreated();
        $photo = $project->photos()->sole();
        $barangay = Barangay::create(['municipality_id' => $this->barangay->municipality_id,
            'name' => 'Corrected barangay', 'psgc_code' => '0799999992']);
        $data = ['name' => $site->name, 'municipality_id' => $barangay->municipality_id, 'barangay_id' => $barangay->id,
            'previous_latitude' => 10.3, 'previous_longitude' => 123.95, 'latitude' => 10.300451, 'longitude' => 123.951234];
        $confirm = ['same_site' => '1'];
        $edit = route('projects.sites.correct', [$project, $site]);
        $details = route('project-map.locations.show', $site);
        $public = route('public.map.site', [$this->association, $site]);
        $feed = route('public.project-sites', ['association' => $this->association->id]);
        $publication = route('projects.sites.publication', [$project, $site]);
        $publish = ['published' => true, 'checked_on' => $this->today];
        $this->patchJson($publication, $publish)->assertNoContent();
        $this->get($details)->assertOk()->assertDontSee('Edit Location');
        $this->patchJson($edit, $confirm + $data)->assertUnprocessable()->assertSee('Unpublish');
        $this->patchJson($publication, ['published' => false])->assertNoContent();
        $this->get($details)->assertOk()->assertSee('Edit Location')->assertDontSee('Archive Site');
        $this->get($details.'?mode=correct')->assertOk()->assertSee('Previous coordinates')->assertSee('Proposed coordinates')
            ->assertSee('Save Location')->assertSee($edit)->assertDontSee('operation_key')->assertSee('Use Current Location');
        $this->patchJson($edit, $data)->assertUnprocessable()->assertJsonValidationErrors('same_site');
        $this->patchJson($edit, ['latitude' => 8] + $confirm + $data)->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->actingAs($this->formerFo)->patchJson($edit, $confirm + $data)->assertNotFound();
        $this->actingAs($this->secretary)->patchJson($edit, $confirm + $data)->assertForbidden();
        $this->actingAs($this->fo)->patch($edit, $confirm + $data)->assertRedirect($details);
        $this->get($details)->assertOk()->assertSee('10.300451')->assertSee('123.951234')->assertSee('Corrected barangay');
        $this->patchJson($edit, $confirm + $data)->assertUnprocessable()->assertSee('saved location changed');
        self::assertSame($site->id, $project->sites()->sole()->id);
        self::assertSame($project->id, $site->refresh()->project_id);
        self::assertNull($site->verified_on);
        self::assertNull($site->verified_by);
        self::assertSame('SRID=4326;POINT(123.951234 10.300451)', DB::table('project_sites')->where('id', $site->id)
            ->selectRaw('extensions.ST_AsEWKT(geom) as point')->value('point'));
        $audit = ProjectAuditLog::where('record_id', $site->id)->where('action', 'site_corrected')->sole();
        self::assertSame($this->fo->id, $audit->actor_id);
        self::assertNotNull($audit->submitted_at);
        foreach (['longitude', 'latitude'] as $key) {
            self::assertSame($data['previous_'.$key], (float) $audit->old_values[$key]);
            self::assertSame($data[$key], (float) $audit->new_values[$key]);
        }
        self::assertSame($installations, $site->installations()->orderBy('id')->pluck('id')->all());
        self::assertSame($site->id, $unit->refresh()->site_id);
        self::assertSame($unit->id, $inspection->refresh()->unit_id);
        self::assertSame($unit->id, $cycle->refresh()->unit_id);
        self::assertSame($photo->id, $project->photos()->sole()->id);
        Storage::disk('local')->assertExists($photo->path);
        $this->getJson($feed)->assertJsonCount(0, 'features');
        $this->get($public)->assertNotFound();
        $this->patchJson($publication, ['published' => true])->assertUnprocessable();
        $this->patchJson($publication, $publish)->assertNoContent();
        $this->getJson($feed)->assertJsonCount(1, 'features')->assertJsonPath('features.0.id', $site->id)
            ->assertJsonPath('features.0.geometry.coordinates', [123.951234, 10.300451]);
        $this->get($public)->assertOk()->assertSee('Corrected barangay');
    }

    public function test_gallery_byte_limits_decoding_metadata_and_private_storage(): void
    {
        $project = $this->approve();
        $site = $this->pin($project);
        app(Sites::class)->publish($this->admin, $project, $site, $this->today);
        $disk = Storage::fake('r2');
        // A Windows fake cannot model object ACLs. Check the options at the storage boundary.
        $spy = \Mockery::mock($disk)->makePartial();
        Storage::set('r2', $spy);
        config(['filesystems.private_uploads' => 'r2']);
        $url = route('projects.photos.store', $project);
        $headers = ['Accept' => 'application/json'];
        $jpeg = UploadedFile::fake()->image('photo.jpg')->get();
        $this->actingAs($this->fo);
        foreach (['photo.webp', 'photo.gif', 'photo.svg', 'photo.heic', 'photo.pdf', 'photo.png'] as $name) {
            $this->post($url, ['photo' => UploadedFile::fake()->createWithContent($name, $jpeg)], $headers)
                ->assertUnprocessable()->assertJsonValidationErrors('photo');
        }
        foreach ([substr($jpeg, 0, 50), 'disguised', str_pad($jpeg, 8388609, "\0")] as $invalid) {
            $this->post($url, ['photo' => UploadedFile::fake()->createWithContent('test.jpg', $invalid)], $headers)->assertUnprocessable();
        }
        $metadata = "Exif\0\0SYNTHETIC-GPS-COORDINATES";
        $bytes = substr($jpeg, 0, 2)."\xff\xe1".pack('n', strlen($metadata) + 2).$metadata.substr($jpeg, 2);
        $file = UploadedFile::fake()->createWithContent('test.JPEG', str_pad($bytes, 8388608, "\0"));
        $id = $this->post($url, ['photo' => $file], $headers)->assertCreated()->assertJsonMissingPath('path')->json('id');
        $photo = ProjectPhoto::findOrFail($id);
        self::assertStringStartsWith('project-gallery/r2/', $photo->path);
        self::assertSame(8388608, $disk->size($photo->path));
        $spy->shouldHaveReceived('putFileAs')->once()->with('project-gallery/r2', $file, basename($photo->path), 'private');
        $this->get("$url/$id")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $public = route('public.map.photo', $id);
        $this->get($public)->assertNotFound();
        $this->patchJson("$url/$id/visibility", ['published' => true])->assertOk();
        $response = $this->get($public)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        self::assertStringNotContainsString('SYNTHETIC-GPS', $response->streamedContent());
        $this->patchJson("$url/$id/visibility", ['published' => false])->assertOk();
        $this->get($public)->assertNotFound();
        $this->actingAs($this->formerFo)->post($url, ['photo' => $file], $headers)->assertForbidden();
        $this->actingAs($this->secretary)->deleteJson("$url/$id", ['confirm' => true])->assertNotFound();
        $this->assertDatabaseHas('project_photos', ['id' => $id]);
        $this->actingAs($this->admin)->get(route('admin.projects.photos.index', $project))->assertOk()->assertDontSee($photo->path);
    }

    public function test_gallery_capacity_replacement_failure_removal_and_lock_order(): void
    {
        $project = $this->approve();
        $url = route('projects.photos.store', $project);
        $this->actingAs($this->fo);
        $image = fn () => ['photo' => UploadedFile::fake()->image('sea.png')];
        $headers = ['Accept' => 'application/json'];
        DB::enableQueryLog();
        for ($i = 0; $i < 10; $i++) {
            $id = $this->post($url, $image(), $headers)->assertCreated()->json('id');
        }
        $this->post($url, $image(), $headers)->assertUnprocessable();
        $counts = 0;
        $locks = 0;
        foreach (DB::getQueryLog() as $query) {
            if (str_contains($query['query'], 'from "projects"') && str_contains($query['query'], 'for update')) {
                $locks++;
            }
            if (str_contains($query['query'], 'count(*) as aggregate from "project_photos"')) {
                self::assertGreaterThan(0, $locks);
                $counts++;
                $locks--;
            }
        }
        DB::disableQueryLog();
        self::assertSame(11, $counts);
        $photo = ProjectPhoto::findOrFail($id);
        $original = $photo->path;
        $this->patchJson("$url/$id/caption", ['caption' => 'First image'])->assertOk();
        $this->patchJson("$url/$id/visibility", ['published' => true])->assertOk();
        $this->post("$url/$id/replace", $image(), $headers)->assertUnprocessable();
        $confirm = ['confirm' => 1];
        $this->post("$url/$id/replace", ['photo' => UploadedFile::fake()->image('bad.gif')] + $confirm, $headers)->assertUnprocessable();
        config(['filesystems.private_uploads' => 'unavailable']);
        $this->post("$url/$id/replace", $image() + $confirm, $headers)->assertUnprocessable();
        config(['filesystems.private_uploads' => 'local']);
        $rejectAudit = true;
        ProjectAuditLog::creating(function ($entry) use (&$rejectAudit) {
            if ($entry->action === 'gallery_replace' && $rejectAudit) {
                $rejectAudit = false;

                return false;
            }
        });
        $this->post("$url/$id/replace", $image() + $confirm, $headers)->assertUnprocessable();
        self::assertFalse($rejectAudit);
        self::assertCount(10, Storage::disk('local')->allFiles('project-gallery'));
        self::assertSame($original, $photo->refresh()->path);
        Storage::disk('local')->assertExists($original);
        $this->actingAs($this->admin)->post("$url/$id/replace", $image() + $confirm, $headers)->assertOk();
        self::assertNotSame($original, $photo->refresh()->path);
        self::assertSame('First image', $photo->caption);
        self::assertNotNull($photo->published_at);
        Storage::disk('local')->assertMissing($original);
        $this->deleteJson("$url/$id")->assertUnprocessable();
        $this->deleteJson("$url/$id", $confirm)->assertOk();
        $this->assertDatabaseMissing('project_photos', ['id' => $id]);
        Storage::disk('local')->assertMissing($photo->path);
        self::assertCount(9, Storage::disk('local')->allFiles('project-gallery'));
    }

    public function test_gallery_tenth_slot_excludes_an_independent_project_writer(): void
    {
        // Another session cannot see this test's uncommitted parents. Only borrow a retained synthetic key.
        $project = Project::query()->withLiveApproval()->whereNull('archived_at')
            ->whereIn('implementation_status', ['Not Started', 'Ongoing'])
            ->where(fn ($q) => $q->whereLike('project_name', '%synthetic%')->orWhereLike('project_name', 'phase4b2-%'))
            ->whereDoesntHave('association', fn ($q) => $q->whereNotNull('archived_at'))->first();
        if (! $project || ProjectPhoto::where('project_id', $project->id)->whereNull('issue_id')->exists()) {
            self::markTestSkipped('Requires an existing empty synthetic gallery visible to both transactions.');
        }
        $other = DB::build(['name' => 'gallery_observer'] + DB::connection()->getConfig())->getPdo();
        $target = $other->query('select current_database(),host(inet_server_addr()),inet_server_port(),pg_backend_pid()')->fetch(\PDO::FETCH_NUM);
        self::assertSame(['assocmap_phase1_test', '127.0.0.1', 55433], array_slice($target, 0, 3));
        self::assertNotSame(DB::scalar('select pg_backend_pid()'), $target[3]);
        for ($i = 0; $i < 9; $i++) {
            ProjectPhoto::forceCreate(['project_id' => $project->id, 'uploaded_by' => $this->admin->id,
                'path' => 'project-photos/'.Str::uuid().'.png', 'caption' => 'Synthetic private still']);
        }
        $contended = false;
        DB::listen(function ($query) use ($other, $project, &$contended) {
            if ($contended || ! str_contains($query->sql, 'count(*) as aggregate from "project_photos"')) {
                return;
            }
            $other->beginTransaction();
            try {
                $other->prepare('select id from projects where id = ? for update nowait')->execute([$project->id]);
                self::fail('A competing writer obtained the project lock during the capacity check.');
            } catch (\PDOException $e) {
                self::assertSame('55P03', $e->getCode());
                $contended = true;
            } finally {
                $other->rollBack();
            }
        });
        $url = route('projects.photos.store', $project);
        $this->actingAs($this->admin)->post($url, ['photo' => UploadedFile::fake()->image('tenth.png')],
            ['Accept' => 'application/json'])->assertCreated();
        self::assertTrue($contended);
        $this->post($url, ['photo' => UploadedFile::fake()->image('next.png')], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_gallery_selected_pin_excludes_other_projects_and_rechecks_assignment(): void
    {
        $project = $this->approve();
        $otherCommodity = Commodity::query()->create(['name' => 'Synthetic commodity '.Str::ulid()]);
        $other = app(ApprovalImport::class)->import($this->fo, $this->association, $otherCommodity,
            $this->pdf('second-gallery'), ['project_name' => 'Separate gallery project'] + $this->review());
        $first = $this->pin($project);
        $second = $this->pin($other);
        $sites = app(Sites::class);
        $sites->publish($this->admin, $project, $first, $this->today);
        $sites->publish($this->fo, $other, $second, $this->today);
        $this->actingAs($this->fo);
        foreach ([$project, $other] as $parent) {
            for ($i = 1; $i <= 10; $i++) {
                $photo = ProjectPhoto::forceCreate(['project_id' => $parent->id, 'uploaded_by' => $this->fo->id,
                    'path' => 'project-photos/'.Str::uuid().'.png', 'caption' => $parent->project_name.' still '.$i,
                    'published_at' => now()]);
            }
        }
        $this->get(route('public.map.site', [$this->association, $first]))->assertOk()
            ->assertSee($project->project_name.' still 10')->assertDontSee($other->project_name);
        $this->get(route('public.map.site', [$this->association, $second]))->assertOk()
            ->assertSee($other->project_name.' still 1')->assertDontSee($project->project_name);
        $this->get(route('public.map.association', $this->association))->assertOk()
            ->assertSee($project->project_name.' still 1')->assertSee($other->project_name.' still 1');
        $this->patchJson(route('projects.photos.visibility', [$project, $photo]), ['published' => false])->assertNotFound();
        $this->get(route('projects.photos.preview', [$project, $photo]))->assertNotFound();
        $this->get(route('public.map.photo', $photo))->assertNotFound();
        DB::table('field_assignments')->where('association_id', $this->association->id)
            ->where('field_officer_id', $this->fo->id)->update(['field_officer_id' => $this->formerFo->id]);
        $this->patchJson(route('projects.photos.visibility', [$other, $photo]), ['published' => false])->assertNotFound();
        $this->denies(fn () => $sites->withdraw($this->fo, $project, $first));
        self::assertNotNull($photo->refresh()->published_at);
        $this->expectException(ValidationException::class);
        app(ProjectGallery::class)->change($this->fo, $other, 'remove', ['confirm' => 1], $photo->id);
    }

    public function test_gallery_selected_pin_visibility_and_last_site_removal(): void
    {
        $project = $this->approve();
        $sites = app(Sites::class);
        $first = $this->pin($project);
        $next = $sites->placePin($this->fo, $project, $this->barangay, 'Second site', 123.93, 10.4);
        $url = fn ($pin) => route('public.map.site', [$this->association, $pin]);
        $sites->publish($this->admin, $project, $first, $this->today);
        $this->get($url($first))->assertOk()->assertSee('No project photos available yet.');
        $this->get($url($next))->assertNotFound();
        $sites->publish($this->fo, $project, $next, $this->today);
        $upload = route('projects.photos.store', $project);
        $this->actingAs($this->fo);
        $browse = route('public.application.associations', $this->barangay->municipality_id);
        $profile = route('public.application.profile', [$this->barangay->municipality_id, $this->association]);
        $images = [];
        foreach (['Private image', 'Visible on both sites'] as $caption) {
            $id = $this->post($upload, ['photo' => UploadedFile::fake()->image('pin.png'), 'caption' => $caption],
                ['Accept' => 'application/json'])->assertCreated()->json('id');
            $images[] = route('public.map.photo', $id);
        }
        $this->patchJson("$upload/$id/visibility", ['published' => true])->assertOk();
        $public = route('public.map.photo', $id);
        auth('web')->forgetUser();
        $this->get($browse)->assertOk()->assertSee($public)->assertDontSee($images[0])->assertDontSee('project-gallery/');
        $this->get($profile)->assertOk()->assertSee($project->project_name)->assertDontSee($images[0]);
        foreach ([$first, $next] as $pin) {
            $this->get($url($pin))->assertOk()->assertSee($pin->name)->assertSee('Visible on both sites')
                ->assertSee($public)->assertDontSee('Private image')->assertDontSee('project-gallery/');
        }
        $sites->withdraw($this->fo, $project, $first);
        $this->get($url($first))->assertNotFound();
        $this->get($url($next))->assertOk()->assertSee($public);
        $this->get($public)->assertOk();
        $this->actingAs($this->admin)->postJson(route('projects.sites.archive', [$project, $first]), ['confirm' => true])->assertNoContent();
        $this->get($public)->assertOk();
        $sites->withdraw($this->admin, $project, $next);
        $this->get($public)->assertNotFound();
        $this->get($browse)->assertOk()->assertDontSee($public)->assertDontSee($images[0]);
        $this->get($profile)->assertOk()->assertDontSee($project->project_name);
        $this->get($url($next))->assertNotFound();
        $sites->publish($this->admin, $project, $next, $this->today);
        $this->get($public)->assertOk();
        $this->deleteJson("$upload/$id", ['confirm' => true])->assertOk();
        $this->get($public)->assertNotFound();
    }
}
