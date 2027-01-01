<?php

namespace Tests\ProjectPhase2A;

use App\Models\Association;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectPhoto;
use App\Models\ProjectSiteDamage;
use App\Models\ProjectStatus;
use App\Models\ProjectUnit;
use App\Models\ProjectUnitStatus;
use App\Models\User;
use App\Services\Project\ApprovalImport;
use App\Services\Project\Finances;
use App\Services\Project\Harvests;
use App\Services\Project\Issues;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Sites;
use App\Services\Project\Stocking;
use App\Services\Project\Units;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait ProjectSiteHttpScenarios
{
    public function test_first_site_links_open_the_selected_project_editor_only_for_eligible_staff(): void
    {
        $project = $this->approve();
        $map = route('project-map.index', ['mode' => 'add', 'project' => $project]);
        $link = $map.'#location-details';
        $admin = route('admin.projects.show', $project);
        $officer = route('field-officer.projects.show', $project);
        $member = route('member.projects.show', $project);

        foreach (['', '?tab=sites'] as $tab) {
            $this->actingAs($this->admin)->get($admin.$tab)->assertOk()->assertSee($link)->assertSee('Add Project Site');
            $this->actingAs($this->fo)->get($officer.$tab)->assertOk()->assertSee($link);
            $this->actingAs($this->secretary)->get($member.$tab)->assertOk()->assertDontSee($link);
        }
        $this->actingAs($this->fo)->get($map)->assertOk()->assertSee('data-gis-editor')
            ->assertSee(route('projects.sites.store', ['project' => $project, 'workspace' => 'project-map']));

        foreach ([ProjectStatus::Suspended, ProjectStatus::Completed] as $status) {
            $project->forceFill(['workflow_status' => $status])->save();
            $this->get($officer)->assertOk()->assertDontSee($link);
            $this->get($officer.'?tab=sites')->assertOk()->assertDontSee($link);
        }
        $project->forceFill(['workflow_status' => ProjectStatus::NotStarted])->save();
        $this->pin($project);
        $this->get($officer)->assertOk()->assertDontSee($link)->assertSee('Open project map');
        $this->get($officer.'?tab=sites')->assertOk()->assertDontSee($link)->assertSee('data-sites-units');
    }

    public function test_sites_units_workspace_projects_scoped_history_and_full_site_counts(): void
    {
        $project = $this->approve();
        $sites = $this->siteUrl($project);
        $this->actingAs($this->secretary)->getJson($sites.'?workspace=1')->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonPath('record_installation', false)->assertJsonPath('verify_readiness', false)
            ->assertJsonPath('register_unit', false)->assertJsonPath('inspection_history', false);
        $site = $this->pin($project);
        $other = $this->pin($project);
        $siteUrl = $this->siteUrl($project, $site->id);
        $this->legacyInstallation($project, $site, $this->yesterday, $this->today);
        $this->getJson($siteUrl.'/installations?workspace=1')->assertOk()
            ->assertJsonPath('installation_dates.started_on', $this->yesterday)
            ->assertJsonPath('installation_dates.completed_on', $this->today)
            ->assertJsonPath('data.0.recorder_name', $this->secretary->first_name.' '.$this->secretary->last_name);

        $service = app(Units::class);
        $ready = $service->create($this->fo, $project, $site, 'Ready cage', 'cage');
        $service->inspect($this->fo, $project, $site, $ready, $this->today, 'Clear inspection');
        for ($number = 1; $number <= 25; $number++) {
            $service->create($this->fo, $project, $site, 'Cage '.$number, 'cage');
        }
        $service->create($this->fo, $project, $other, 'Different site', 'cage');
        $list = $siteUrl.'/units';
        $history = $list.'/'.$ready->id.'/inspections?workspace=1';
        $this->getJson($list.'?workspace=1')->assertOk()->assertJsonCount(25, 'data')
            ->assertJsonPath('unit_counts.total', 26)->assertJsonPath('unit_counts.ready', 1);
        $this->getJson($list.'?workspace=1&page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($list.'?workspace=1&q=ready&status=ready')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ready->id)->assertJsonPath('data.0.growing_cycle', false)
            ->assertJsonPath('unit_counts.planned', 25);
        $this->getJson($list.'?workspace=1&status=invalid')->assertUnprocessable();
        $this->getJson($history)->assertForbidden();

        $this->actingAs($this->admin)->getJson($sites.'?workspace=1')->assertOk()
            ->assertJsonMissingPath('data.0.longitude')->assertJsonMissingPath('data.0.latitude')
            ->assertJsonPath('inspection_history', true)->assertJsonPath('inspect_unit', false)
            ->assertJsonPath('verify_readiness', false);
        $this->getJson($history)->assertOk()->assertJsonPath('data.0.inspector_name', $this->fo->first_name.' '.$this->fo->last_name)
            ->assertJsonMissingPath('data.0.operation_key');
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
        self::assertSame($this->yesterday, $project->actual_start_date->toDateString());
        self::assertSame(0, $project->cycles()->count());

        $project->forceFill(['workflow_status' => ProjectStatus::Suspended])->save();
        $this->actingAs($this->fo)->getJson($sites.'?workspace=1')->assertOk()
            ->assertJsonPath('record_installation', false)->assertJsonPath('register_unit', false)->assertJsonPath('inspect_unit', true);
        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->getJson($sites.'?workspace=1')->assertOk()->assertJsonPath('inspect_unit', false)->assertJsonPath('inspection_history', true);
        $this->actingAs($this->otherSecretary)->getJson($sites.'?workspace=1')->assertForbidden();
    }

    public function test_site_http_pin_publication_and_last_live_allocation_privacy(): void
    {
        $project = $this->approve();
        $url = $this->siteUrl($project);
        $map = '/map/project-sites.geojson';
        $payload = [
            'name' => 'Synthetic pin', 'barangay_id' => $this->barangay->id,
            'longitude' => 123.95, 'latitude' => 10.3,
            'operation_key' => (string) Str::uuid(),
        ];

        $this->postJson($url, $payload)->assertUnauthorized();
        $this->actingAs($this->secretary)->postJson($url, $payload)->assertForbidden();
        $this->actingAs($this->formerFo)->postJson($url, $payload)->assertForbidden();
        $this->actingAs($this->fo)->postJson($url, ['longitude' => 10.3, 'latitude' => 123.95] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['longitude', 'latitude']);
        $this->postJson($url, ['barangay_id' => 99999999] + $payload)->assertUnprocessable()->assertJsonValidationErrors('barangay_id');

        $site = $this->postJson($url, $payload + ['published_at' => now()->toISOString(), 'published_by' => $this->fo->id])
            ->assertCreated()->json('id');
        $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.0.damaged', false)->assertJsonPath('data.0.published_at', null);
        self::assertSame('SRID=4326;POINT(123.95 10.3)', DB::table('project_sites')->where('id', $site)
            ->selectRaw('extensions.ST_AsEWKT(geom) as point')->value('point'));

        $publication = "$url/$site/publication";
        $this->getJson($map)->assertOk()->assertJsonMissing(['id' => $site]);
        $location = route('project-map.locations.show', $site);
        $this->get($location)->assertOk()->assertSee('Publish Site')->assertSee('Date location was checked');
        $this->patchJson($publication, ['published' => true])->assertUnprocessable()->assertJsonValidationErrors('checked_on');
        $this->actingAs($this->formerFo)->patchJson($publication, ['published' => true, 'checked_on' => $this->today])->assertNotFound();
        $this->actingAs($this->fo);
        $project->forceFill(['workflow_status' => ProjectStatus::Suspended])->save();
        $this->get($location)->assertOk()->assertDontSee('Publish Site');
        $this->patchJson($publication, ['published' => true, 'checked_on' => $this->today])->assertUnprocessable();
        $project->forceFill(['workflow_status' => ProjectStatus::NotStarted])->save();
        $this->actingAs($this->fo)->patch($publication.'?workspace=project-map',
            ['published' => '1', 'checked_on' => $this->today])->assertRedirect($location)->assertSessionHas('status', 'Location published.');
        $this->assertDatabaseHas('project_sites', ['id' => $site, 'published_by' => $this->fo->id, 'verified_by' => $this->fo->id]);
        $this->getJson($map)->assertOk()->assertJsonFragment(['id' => $site]);
        $this->get($location)->assertOk()->assertSee('Unpublish Site');
        $this->patchJson($publication, ['published' => false])->assertNoContent();
        $this->getJson($map)->assertJsonMissing(['id' => $site]);
        $this->patchJson($publication, ['published' => true, 'checked_on' => $this->today])->assertNoContent();

        $this->actingAs($this->admin)->get($location)->assertOk()->assertSee('Unpublish Site');
        $this->actingAs($this->admin)->patchJson($publication, ['published' => false])->assertNoContent();
        $this->patchJson($publication, ['published' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('checked_on');
        $this->patchJson($publication, ['published' => true, 'checked_on' => $this->future()])
            ->assertUnprocessable()->assertJsonValidationErrors('checked_on');
        $this->patchJson($publication, ['published' => true, 'checked_on' => $this->today])->assertNoContent();
        $this->patchJson($publication, ['published' => true, 'checked_on' => $this->today])->assertUnprocessable();
        auth('web')->forgetUser();
        $feature = collect($this->getJson($map)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->json('features'))->firstWhere('id', $site);
        self::assertSame([
            'type' => 'Feature', 'id' => $site, 'geometry' => ['type' => 'Point', 'coordinates' => [123.95, 10.3]],
            'properties' => [
                'name' => 'Synthetic pin', 'project_id' => $project->id, 'project_name' => $project->project_name,
                'association_id' => $this->association->id, 'association_name' => $this->association->name,
                'membership_applications_open' => false, 'species' => $this->commodity->name,
                'farming_method' => $project->production_system, 'barangay' => $this->barangay->name,
                'municipality_id' => $this->barangay->municipality_id, 'municipality' => $this->barangay->municipality->name,
            ],
        ], $feature);

        $this->actingAs($this->admin)->patchJson($publication, ['published' => false])->assertNoContent();
        $this->getJson($map)->assertJsonMissing(['id' => $site]);
        $this->patchJson($publication, ['published' => true, 'checked_on' => $this->today])->assertNoContent();
        $original = $this->input($project);
        app(ApprovalImport::class)->import($this->fo, $this->association, $this->commodity, $this->pdf('supplement'), $this->review('2000'));
        app(ApprovalImport::class)->voidAllocation($this->admin, $project, $original, 'Synthetic void', $this->today);
        $this->getJson($map)->assertOk()->assertJsonFragment(['id' => $site]);

        $last = $project->inputs()->whereNull('voided_at')->sole();
        $this->postJson(route('projects.approval-allocations.void', [$project, $last]), [
            'reason' => 'Synthetic final void', 'event_on' => $this->today,
        ])->assertNoContent();
        self::assertNotNull($project->refresh()->approval_document_id);
        auth('web')->forgetUser();
        $this->getJson($map)->assertOk()->assertJsonMissing(['id' => $site]);
        $this->actingAs($this->admin)->patchJson($publication, ['published' => false])->assertNoContent();
        $this->patchJson($publication, ['published' => true, 'checked_on' => $this->today])->assertUnprocessable();
    }

    public function test_public_map_uuid_filters_details_and_photos_follow_current_publication(): void
    {
        $project = $this->approve();
        $project->forceFill(['project_description' => 'PRIVATE PROJECT DESCRIPTION'])->save();
        $site = $this->pin($project);
        $unpublished = app(Sites::class)->placePin($this->fo, $project, $this->barangay, 'Hidden pin', 123.94, 10.29);
        $this->association->forceFill(['membership_applications_open' => true])->save();
        $municipality = $this->barangay->municipality;
        $municipality->forceFill(['is_active' => true])->save();
        $feed = route('public.project-sites', ['association' => $this->association->id]);
        $detail = route('public.map.association', $this->association);
        $profile = route('public.application.profile', [$municipality, $this->association]);
        $fictional = (string) Str::uuid7();

        $this->getJson(route('public.project-sites', ['association' => 17]))->assertUnprocessable()->assertJsonValidationErrors('association');
        $this->getJson(route('public.project-sites', ['association' => $fictional]))->assertOk()->assertJsonCount(0, 'features');
        $this->get(route('public.map.association', $fictional))->assertNotFound();
        $this->get($detail)->assertNotFound();
        $this->get($profile)->assertOk()->assertDontSee($project->project_name);

        $photo = ProjectPhoto::query()->forceCreate([
            'project_id' => $project->id, 'uploaded_by' => $this->admin->id,
            'path' => 'project-photos/synthetic.png', 'caption' => 'Synthetic public still',
        ]);
        $disk = Storage::fake('local');
        $disk->put($photo->path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAC0lEQVQImWNgQAYAAA4AAbGa6gYAAAAASUVORK5CYII='));
        $photoUrl = route('public.map.photo', $photo);
        $this->get($photoUrl)->assertNotFound();
        $this->actingAs($this->admin)->patch(route('admin.projects.photos.visibility', [$project, $photo]), ['published' => true])->assertRedirect();
        $this->get($photoUrl)->assertNotFound();
        $this->patchJson($this->siteUrl($project, $site->id).'/publication', [
            'published' => true, 'checked_on' => $this->today,
        ])->assertNoContent();
        $staffMap = route('gis.locations.show', $unpublished);
        $memberMap = route('member.project-map.locations.show', $site);
        $this->get($staffMap)->assertOk()->assertSee('Hidden pin');
        $this->actingAs($this->fo)->get($staffMap)->assertOk()->assertSee('Hidden pin');
        $this->actingAs($this->formerFo)->get($staffMap)->assertNotFound();
        $this->actingAs($this->secretary)->get($memberMap)->assertOk()->assertDontSee('Hidden pin');
        $this->get(route('member.project-map.locations.show', $unpublished))->assertNotFound();
        $this->actingAs($this->otherSecretary)->get($memberMap)->assertNotFound();
        auth('web')->forgetUser();
        $this->getJson($feed)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'features')->assertJsonPath('features.0.id', $site->id)
            ->assertJsonPath('features.0.properties.project_id', $project->id)
            ->assertJsonPath('features.0.properties.association_id', $this->association->id)
            ->assertJsonPath('features.0.properties.membership_applications_open', true)
            ->assertJsonMissing(['id' => $unpublished->id]);
        $this->get($detail)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee($project->project_name)->assertSee(route('public.application.start', [$municipality, $this->association]))
            ->assertDontSee('PRIVATE PROJECT DESCRIPTION')->assertDontSee($photo->path);
        $this->get($profile)->assertOk()->assertSee($project->project_name)->assertDontSee('PRIVATE PROJECT DESCRIPTION');
        if (function_exists('imagejpeg')) {
            $response = $this->get($photoUrl)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
                ->assertHeader('Cache-Control', 'no-store, private');
            self::assertStringStartsWith("\xFF\xD8", $response->streamedContent());
        }

        $municipality->forceFill(['is_active' => false])->save();
        $this->getJson($feed)->assertJsonPath('features.0.properties.membership_applications_open', true);
        $this->association->forceFill(['membership_applications_open' => false])->save();
        $this->getJson($feed)->assertJsonPath('features.0.properties.membership_applications_open', false);
        $this->get($detail)->assertOk()->assertSee('Not accepting applications');

        $this->association->forceFill(['membership_applications_open' => true])->save();
        $outside = DB::table('provinces')->insertGetId([
            'region_id' => DB::table('provinces')->where('id', $municipality->province_id)->value('region_id'),
            'name' => 'Outside Cebu', 'psgc_code' => '0799900000',
        ]);
        $municipality->forceFill(['province_id' => $outside, 'is_active' => true])->save();
        $this->getJson($feed)->assertJsonCount(1, 'features')->assertJsonPath('features.0.properties.membership_applications_open', false);
        $this->get($detail)->assertOk()->assertDontSee(route('public.application.start', [$municipality, $this->association]));
        $this->get($profile)->assertNotFound();

        $project->forceFill(['archived_at' => now()])->save();
        $this->getJson($feed)->assertJsonCount(0, 'features');
        $this->get($detail)->assertNotFound();
        $this->get($photoUrl)->assertNotFound();
    }

    public function test_site_http_readiness_requires_current_field_officer_and_a_fresh_decision(): void
    {
        $project = $this->approve();
        $site = $this->pin($project);
        $base = $this->siteUrl($project, $site->id);
        $url = "$base/production-readiness";
        $decision = ['ready' => true, 'readiness_version' => 0, 'findings' => 'Checked access'];

        $this->postJson($url, $decision)->assertUnauthorized();
        $this->actingAs($this->formerFo)->postJson($url, $decision)->assertNotFound();
        $this->actingAs($this->otherSecretary)->postJson($url, $decision)->assertNotFound();
        $this->actingAs($this->admin)->postJson($url, $decision)->assertForbidden();
        $this->actingAs($this->secretary)->postJson($url, $decision)->assertForbidden();
        foreach (['start', 'complete'] as $event) {
            $this->postJson("$base/installations/$event", ['event_on' => $this->today])->assertGone();
        }
        self::assertFalse($site->installations()->exists());
        $this->actingAs($this->fo)->getJson($this->siteUrl($project).'?workspace=1')->assertOk()
            ->assertJsonPath('verify_readiness', true)->assertJsonPath('data.0.production_ready', false);
        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(array_keys($decision));
        $other = app(ApprovalImport::class)->import($this->admin, Association::query()->visibleTo($this->otherSecretary)->sole(),
            $this->commodity, $this->pdf('foreign readiness'), $this->review());
        $this->postJson($this->siteUrl($other, $site->id).'/production-readiness', $decision)->assertNotFound();
        $this->postJson($url, ['findings' => '  '] + $decision)->assertUnprocessable();
        $this->withoutVite();
        $this->get("/projects/{$project->id}/site-readiness")->assertOk()->assertSee('Not Ready')
            ->assertDontSee('Installation start')->assertDontSee('Return site');
        $this->postJson($url, $decision + ['actor_id' => $this->admin->id])->assertNoContent();
        self::assertTrue($site->refresh()->production_ready);
        self::assertNull($project->refresh()->actual_start_date);
        $log = ProjectAuditLog::query()->where('record_id', $site->id)->where('action', 'site_readiness_changed')->sole();
        self::assertSame($this->fo->id, $log->actor_id);
        self::assertSame('Checked access', $log->reason);
        self::assertNotNull($log->submitted_at);
        $this->getJson("/projects/{$project->id}/site-readiness")->assertOk()->assertJsonPath('data.0.readiness', 'ready');
        self::assertTrue($log->new_values['production_ready']);
        $this->postJson($url, $decision)->assertUnprocessable();
        $this->postJson($url, ['ready' => false] + $decision)->assertUnprocessable();
        $this->postJson($url, ['ready' => false, 'readiness_version' => 1] + $decision)->assertNoContent();
        $this->postJson($url, $decision)->assertUnprocessable();
        self::assertFalse($site->refresh()->production_ready);
        self::assertSame(2, $site->readiness_version);
        $this->actingAs($this->secretary)->getJson($this->siteUrl($project).'?workspace=1')->assertOk()->assertDontSee('Checked access');
    }

    public function test_site_readiness_blocks_new_cycles_and_preserves_growing_harvests(): void
    {
        [$project, $input, $first, $treasurer, $second, $site] = $this->production();
        $stocking = app(Stocking::class);
        $cycle = $stocking->record($treasurer, $project, $first, $input, $this->today, 10, 'Before withdrawal');
        self::assertSame($this->today, $project->refresh()->actual_start_date->toDateString());
        app(Sites::class)->setReadiness($this->fo, $project, $site, false, 1, 'Access restricted');
        $base = $this->productionUrl($project);
        $this->actingAs($treasurer)->getJson("$base/ready-units")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($base.'/preview?'.http_build_query([
            'unit_id' => $second->id, 'input_id' => $input->id, 'mode' => 'stock',
            'stocked_on' => $this->today, 'stocked_count' => 10,
        ]))->assertUnprocessable()->assertSee('mark this site Ready');
        $this->postJson("$base/units/{$second->id}/stocking", $this->stockPayload($input))->assertUnprocessable();
        $this->denies(fn () => $stocking->register($this->fo, $project, $second, $this->today, 10, 'Existing', ProjectFundingSource::Saad), 'mark this site Ready');
        $this->actingAs($this->admin)->postJson("$base/units/{$second->id}/registration", [
            'operation_key' => (string) Str::uuid(), 'stocked_on' => $this->today, 'stocked_count' => 10,
            'notes' => 'Existing', 'funding_source' => 'saad',
        ])->assertUnprocessable()->assertSee('mark this site Ready');
        $this->actingAs($treasurer);
        self::assertSame('90.000', $this->availableStock($project, $input));
        app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Partial, $this->today, 1);
        self::assertSame(ProductionCycleStatus::Growing, $cycle->refresh()->status);
        app(Sites::class)->setReadiness($this->fo, $project, $site, true, 2, 'Access restored');
        $this->getJson("$base/ready-units")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second->id);
    }

    public function test_site_http_units_enforce_role_type_label_scope_and_inspection_history(): void
    {
        $project = $this->approve();
        $site = $this->pin($project);
        $otherSite = $this->pin($project);
        $url = $this->siteUrl($project, $site->id).'/units';
        $payload = ['label' => 'Cage 1', 'unit_type' => 'Cage'];

        $this->actingAs($this->admin)->postJson($url, $payload)->assertForbidden();
        foreach (['president', 'vice_president', 'treasurer', null] as $position) {
            $member = User::factory()->create();
            if ($position === null) {
                DB::table('memberships')->insert([
                    'id' => Str::uuid7()->toString(), 'association_id' => $project->association_id, 'user_id' => $member->id,
                    'first_name' => 'Synthetic', 'last_name' => 'Member', 'joined_on' => $this->today,
                ]);
            } else {
                $this->assignOfficer($this->association, $member, $this->today, position: $position);
            }
            $this->actingAs($member)->getJson($this->siteUrl($project))->assertOk()->assertJsonMissingPath('data.0.longitude');
            $this->getJson($this->siteUrl($project).'?workspace=1')->assertOk()
                ->assertJsonPath('installation_history', true)->assertJsonPath('record_installation', false);
            $this->getJson($url)->assertOk();
            $this->postJson($url, $payload)->assertForbidden();
            $this->postJson($this->siteUrl($project, $site->id).'/installations/start', ['event_on' => $this->today])->assertGone();
        }
        $this->actingAs($this->otherSecretary)->getJson($url)->assertNotFound();
        $this->actingAs($this->formerFo)->postJson($url, $payload)->assertNotFound();

        $this->actingAs($this->fo)->postJson($url, ['unit_type' => 'pond'] + $payload)->assertUnprocessable();
        $unit = $this->postJson($url, $payload + ['status' => 'ready'])->assertCreated()->json('id');
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.status', 'planned');
        $otherUrl = $this->siteUrl($project, $otherSite->id).'/units';
        $this->postJson($otherUrl, ['label' => ' cage 1 '] + $payload)->assertUnprocessable();

        $decision = ['inspected_on' => $this->today, 'findings' => 'Sound cage', 'operation_key' => (string) Str::uuid()];
        $inspection = "$url/$unit/inspections";
        $this->postJson("$otherUrl/$unit/inspections", $decision)->assertNotFound();
        $this->postJson($inspection, ['inspected_on' => $this->future()] + $decision)->assertUnprocessable();
        $this->postJson($inspection, $decision)->assertCreated();
        $this->postJson("$url/$unit/retire", ['inspected_on' => $this->yesterday] + $decision)->assertUnprocessable();
        $this->actingAs($this->admin)->postJson("$url/$unit/retire", $decision)->assertForbidden();
        $this->actingAs($this->fo)->postJson("$url/$unit/retire", $decision)->assertNoContent();
        $this->postJson($inspection, ['operation_key' => (string) Str::uuid()] + $decision)->assertUnprocessable();
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.status', 'inactive');
        $this->actingAs($this->admin)->getJson($inspection)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['status' => 'ready'])->assertJsonFragment(['status' => 'inactive']);
        $this->actingAs($this->secretary)->getJson($inspection)->assertForbidden();

        $foreignAssociation = Association::query()->visibleTo($this->otherSecretary)->sole();
        $foreign = app(ApprovalImport::class)->import($this->admin, $foreignAssociation,
            $this->commodity, $this->pdf('foreign site'), $this->review());
        $this->actingAs($this->admin)->getJson($this->siteUrl($foreign, $site->id).'/units')->assertNotFound();
        $foreignSite = $this->pin($foreign);
        $foreignIssue = app(Issues::class)->report($this->admin, $foreign, 'site', 'Foreign storm', $this->today, 'Damage',
            ['site_id' => $foreignSite]);
        $this->postJson($this->siteUrl($project, $site->id).'/damage', [
            'issue_id' => $foreignIssue->id, 'incident_on' => $this->today, 'findings' => 'Damage',
        ])->assertNotFound();

        DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on')
            ->update(['field_officer_id' => $this->formerFo->id]);
        $this->actingAs($this->fo)->postJson($url, ['label' => 'Replacement cage'] + $payload)->assertNotFound();
        $this->actingAs($this->formerFo)->postJson($url, ['label' => 'Replacement cage'] + $payload)->assertCreated();
    }

    private function reactivationPayload(): array
    {
        return [
            'inspected_on' => $this->today, 'findings' => 'Replaced and inspected netting. Safe to reopen.',
            'operation_key' => (string) Str::uuid(), 'inspection_count' => 2, 'clearance_count' => 0,
        ];
    }

    public function test_unit_reactivation_preserves_history_and_growing_cycle_and_replays_only_the_same_decision(): void
    {
        [$project, $input, $unit, $treasurer, , $site] = $this->production();
        $stocking = app(Stocking::class);
        $cycle = $stocking->record($treasurer, $project, $unit, $input, $this->today, 10, 'Original stock');
        $harvest = app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Partial, $this->today, 4);
        $sale = app(Finances::class)->sale($treasurer, $project, $harvest, $this->today, 1, 20);
        app(Finances::class)->review($this->fo, $project, $sale, true);
        $this->actingAs($this->fo);
        $records = [$cycle, $cycle->stocking()->sole(), $harvest, $sale];
        $snapshot = fn () => array_map(fn ($record) => $record->refresh()->getAttributes(), $records);
        $before = $snapshot();
        $list = $this->siteUrl($project, $site->id).'/units';
        $url = "$list/{$unit->id}";
        $data = $this->reactivationPayload();
        $this->postJson("$url/retire", ['findings' => 'Torn netting'] + $data)->assertNoContent();
        $this->getJson("$list?workspace=1&status=inactive")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.retirement_findings', 'Torn netting')->assertJsonPath('data.0.inspection_count', 2)
            ->assertJsonPath('data.0.clearance_count', 0)->assertJsonPath('unit_counts.inactive', 1);
        $history = $this->getJson("$url/inspections")->assertOk()->assertJsonCount(2, 'data')->json('data');
        $this->postJson("$url/inspections", $data)->assertUnprocessable();
        $id = $this->postJson("$url/reactivate", $data)->assertCreated()->json('id');
        $this->postJson("$url/reactivate", $data)->assertCreated()->assertExactJson(['id' => $id]);
        $this->postJson("$url/reactivate", ['findings' => 'Changed'] + $data)->assertJsonValidationErrors('operation_key');
        $this->postJson("$url/inspections", $data)->assertJsonValidationErrors('operation_key');
        $this->postJson("$url/reactivate", $this->reactivationPayload())->assertUnprocessable();
        $this->getJson("$list?workspace=1&status=inactive")->assertJsonCount(0, 'data')
            ->assertJsonPath('unit_counts.inactive', 0)->assertJsonPath('unit_counts.ready', 2);
        $this->getJson("$url/inspections")->assertJsonCount(3, 'data')->assertJsonFragment($history[0])->assertJsonFragment($history[1])
            ->assertJsonFragment(['id' => $id, 'status' => 'ready', 'findings' => $data['findings']]);
        self::assertSame(ProjectUnitStatus::Ready, $unit->refresh()->status);
        $audit = ProjectAuditLog::query()->where('record_id', $unit->id)->where('new_values->reactivated', true)->sole();
        self::assertSame('unit_inspected', $audit->action);
        self::assertSame($this->fo->id, $audit->actor_id);
        self::assertNotNull($audit->submitted_at);
        self::assertSame('inactive', $audit->old_values['status']);
        self::assertSame('ready', $audit->new_values['status']);
        self::assertSame($id, $audit->new_values['inspection_id']);
        self::assertSame($before, $snapshot());
        $this->denies(fn () => $stocking->record($treasurer, $project, $unit, $input, $this->today, 5, 'Duplicate'));
        self::assertSame(1, $unit->cycles()->count());

        $this->postJson("$url/retire", $data)->assertNoContent();
        $this->postJson("$url/reactivate", $this->reactivationPayload())->assertUnprocessable();
        $this->postJson("$url/reactivate", $data)->assertCreated()->assertExactJson(['id' => $id]);
        self::assertSame(ProjectUnitStatus::Inactive, $unit->refresh()->status);
        self::assertSame(4, $unit->inspections()->count());
    }

    public function test_unit_reactivation_rechecks_role_scope_state_dates_and_assignment(): void
    {
        [$project, , $unit, $treasurer, , $site] = $this->production();
        $units = app(Units::class);
        $list = $this->siteUrl($project, $site->id).'/units';
        $url = "$list/{$unit->id}/reactivate";
        $data = $this->reactivationPayload();
        $planned = $units->create($this->fo, $project, $site, 'C', 'Cage');
        $this->actingAs($this->fo)->postJson("$list/{$planned->id}/reactivate", ['inspection_count' => 0] + $data)->assertUnprocessable();
        $this->postJson($url, ['inspection_count' => 1] + $data)->assertUnprocessable();
        $units->retire($this->fo, $project, $site, $unit, $this->today, 'Unsafe cage');
        foreach ([$this->admin, $this->secretary, $treasurer] as $actor) {
            $this->actingAs($actor)->postJson($url, $data)->assertForbidden();
            $this->getJson("$list?workspace=1&status=inactive")->assertOk()->assertJsonMissingPath('data.0.retirement_findings');
        }
        $this->actingAs($this->formerFo)->postJson($url, $data)->assertNotFound();
        $other = $this->pin($project);
        $foreign = app(ApprovalImport::class)->import($this->admin, Association::query()->visibleTo($this->otherSecretary)->sole(),
            $this->commodity, $this->pdf('foreign cage'), $this->review());
        $this->actingAs($this->fo)->postJson(str_replace($site->id, $other->id, $url), $data)->assertNotFound();
        $this->postJson(str_replace($project->id, $foreign->id, $url), $data)->assertNotFound();
        foreach (['2026-02-30', $this->yesterday, $this->future(), null] as $date) {
            $this->postJson($url, ['inspected_on' => $date] + $data)->assertUnprocessable()->assertJsonValidationErrors('inspected_on');
        }
        foreach (['findings', 'operation_key', 'inspection_count', 'clearance_count'] as $field) {
            $this->postJson($url, [$field => ' '] + $data)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->postJson($url, $data)->assertUnprocessable();
        DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on')
            ->update(['field_officer_id' => $this->formerFo->id]);
        $this->postJson($url, $data)->assertNotFound();
        self::assertSame(ProjectUnitStatus::Inactive, $unit->refresh()->status);
        self::assertSame(2, DB::table('project_unit_inspections')->where('unit_id', $unit->id)->count());
    }

    public function test_unit_reactivation_requires_clearance_and_does_not_resume_stocking(): void
    {
        [$project, $input, $unit, $treasurer, , $site] = $this->production();
        app(Units::class)->retire($this->fo, $project, $site, $unit, $this->yesterday, 'Unsafe cage');
        $issue = app(Issues::class)->report($this->fo, $project, 'site', 'Storm', $this->yesterday, 'Damage', ['site_id' => $site]);
        $sites = app(Sites::class);
        $damage = $sites->flagDamage($this->fo, $project, $site, $issue, $this->yesterday, 'Damaged mooring');
        $url = $this->siteUrl($project, $site->id)."/units/{$unit->id}/reactivate";
        $data = $this->reactivationPayload();
        $this->actingAs($this->fo)->postJson($url, $data)->assertUnprocessable();
        $sites->clearDamage($this->fo, $project, $site, $this->today, 'Repaired', $damage->id);
        $this->postJson($url, $data)->assertUnprocessable();
        $data['clearance_count'] = 1;
        $this->postJson($url, ['inspected_on' => $this->yesterday] + $data)->assertUnprocessable()->assertJsonValidationErrors('inspected_on');
        $statuses = app(ProjectStatusTransitions::class);
        $statuses->suspend($this->admin, $project, 'Review', $this->today);
        $this->postJson($url, $data)->assertCreated();
        self::assertSame(ProjectStatus::Suspended, $project->refresh()->workflow_status);
        $stocking = app(Stocking::class);
        $stock = fn () => $stocking->record($treasurer, $project, $unit, $input, $this->today, 10, 'Replacement stock');
        $this->denies($stock);
        $this->denies(fn () => $stocking->register($this->fo, $project, $unit, $this->today, 10, 'Existing', ProjectFundingSource::Saad));
        $statuses->resume($this->admin, $project, 'Review complete', $this->today, reviewed: true);
        self::assertFalse($stocking->availableUnits($project)->whereKey($unit->id)->exists());
        $sites->setReadiness($this->fo, $project, $site, true, $site->refresh()->readiness_version, 'Repairs verified');
        self::assertTrue($stocking->availableUnits($project)->whereKey($unit->id)->exists());
        self::assertSame(ProductionCycleStatus::Growing, $stock()->status);
        $this->denies($stock);
    }

    public function test_unit_reactivation_rolls_back_failed_audit_and_reserves_its_operation_key(): void
    {
        [$project, , $unit, , , $site] = $this->production();
        app(Units::class)->retire($this->fo, $project, $site, $unit, $this->today, 'Unsafe cage');
        $url = $this->siteUrl($project, $site->id)."/units/{$unit->id}/reactivate";
        $data = $this->reactivationPayload();
        $fail = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $audit) use (&$fail): void {
            if ($fail && ($audit->new_values['reactivated'] ?? false)) {
                $audit->actor_id = (string) Str::uuid();
            }
        });
        $this->actingAs($this->fo)->postJson($url, $data)->assertInternalServerError()->assertJsonMissingPath('exception');
        self::assertSame(ProjectUnitStatus::Inactive, $unit->refresh()->status);
        self::assertSame(2, $unit->inspections()->count());
        $fail = false;
        $id = $this->postJson($url, $data)->assertCreated()->json('id');
        $inspection = (array) DB::table('project_unit_inspections')->where('id', $id)->sole();
        $competitor = $this->financeBlocker();
        try {
            $competitor->beginTransaction();
            $competitor->statement("SET LOCAL lock_timeout = '400ms'");
            $competitor->table('project_unit_inspections')->insert(['id' => (string) Str::uuid()] + $inspection);
            self::fail('Concurrent inspection must wait on the operation key.');
        } catch (QueryException $exception) {
            self::assertSame('55P03', $exception->errorInfo[0]);
            self::assertStringContainsString('project_unit_inspections_operation_unique', $exception->errorInfo[2]);
        } finally {
            $competitor->rollBack();
            DB::purge('finance_blocker');
        }
        self::assertSame(3, $unit->inspections()->count());
    }

    public function test_site_damage_workspace_limits_issue_choices_and_history_to_authorized_staff_and_the_selected_site(): void
    {
        $project = $this->approve();
        $site = $this->pin($project);
        $other = $this->pin($project);
        $sites = $this->siteUrl($project);
        $base = $this->siteUrl($project, $site->id).'/damage';
        $issues = app(Issues::class);
        $issues->report($this->secretary, $project, 'site', 'Other site', $this->today, 'Other', ['site_id' => $other]);
        $issues->report($this->secretary, $project, 'other', 'Project only', $this->today, 'General', []);
        $issue = $issues->report($this->secretary, $project, 'site', 'Storm', $this->yesterday, 'Broken anchor', ['site_id' => $site]);

        $this->actingAs($this->secretary)->getJson("$sites?workspace=1")->assertOk()
            ->assertJsonPath('damage_history', false)->assertJsonPath('manage_damage', false);
        $this->getJson("$base/issues")->assertForbidden();
        $this->getJson("$base?workspace=1")->assertForbidden();
        $this->actingAs($this->formerFo)->getJson("$base/issues")->assertNotFound();
        $this->getJson("$base?workspace=1")->assertNotFound();

        $this->actingAs($this->fo)->getJson("$sites?workspace=1")->assertOk()
            ->assertJsonPath('damage_history', true)->assertJsonPath('manage_damage', true);
        $this->getJson("$base/issues")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $issue->id)->assertJsonPath('data.0.incident_on', $this->yesterday)
            ->assertJsonPath('data.0.title', 'Storm')->assertJsonMissingPath('data.0.description');
        $this->getJson("$base?workspace=1")->assertOk()->assertJsonCount(0, 'data');
        $id = $this->postJson($base, [
            'issue_id' => $issue->id, 'incident_on' => $this->yesterday, 'findings' => 'Anchor lost',
        ])->assertCreated()->json('id');
        $this->getJson("$base/issues")->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->admin)->getJson("$base?workspace=1&open=1")->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.issue_title', 'Storm')
            ->assertJsonPath('data.0.findings', 'Anchor lost')->assertJsonPath('data.0.cleared_at', null)
            ->assertJsonPath('data.0.recorder_name', $this->fo->first_name.' '.$this->fo->last_name)
            ->assertJsonMissingPath('data.0.recorded_by')->assertJsonMissingPath('data.0.issue');
        $this->postJson("$base/clear", [
            'damage_id' => $id, 'inspected_on' => $this->today, 'findings' => 'Anchor replaced', 'satisfactory' => true,
        ])->assertNoContent();
        $this->getJson("$base?workspace=1&open=1")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("$base/issues")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("$base?workspace=1")->assertOk()->assertJsonPath('data.0.cleared_on', $this->today)
            ->assertJsonPath('data.0.clearance_findings', 'Anchor replaced')
            ->assertJsonPath('data.0.inspector_name', $this->admin->first_name.' '.$this->admin->last_name);
        $this->getJson($this->siteUrl($project, $other->id).'/damage?workspace=1')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_site_http_damage_clearance_reinspection_and_status_guards(): void
    {
        [$project, $input, $first, $treasurer, $second, $site] = $this->production();
        $base = $this->siteUrl($project, $site->id);
        $stocking = app(Stocking::class);
        $growing = $stocking->record($treasurer, $project, $first, $input, $this->today, 10, 'Before damage');
        $unit = "$base/units/{$second->id}";
        $beforeDamage = ['inspected_on' => $this->today, 'findings' => 'Ready before storm', 'operation_key' => (string) Str::uuid()];
        $priorInspection = $this->actingAs($this->fo)->postJson("$unit/inspections", $beforeDamage)->assertCreated()->json('id');
        $issue = app(Issues::class)->report($this->secretary, $project, 'site', 'Storm', $this->today, 'Damage', ['site_id' => $site]);
        $otherSite = $this->pin($project);
        $other = app(Issues::class)->report($this->secretary, $project, 'site', 'Storm elsewhere', $this->today, 'Damage',
            ['site_id' => $otherSite]);
        $units = app(Units::class);
        app(Sites::class)->setReadiness($this->fo, $project, $otherSite, true, 0, 'Verified');
        $unaffected = $units->create($this->fo, $project, $otherSite, 'Undamaged cage', 'Cage');
        $units->inspect($this->fo, $project, $otherSite, $unaffected, $this->today, 'Ready', dimensions: $this->cageMeasurements());
        $damageData = ['issue_id' => $issue->id, 'incident_on' => $this->today, 'findings' => 'Storm damage'];
        $this->actingAs($this->secretary)->postJson("$base/damage", $damageData)->assertForbidden();
        $this->actingAs($this->fo)->postJson("$base/damage", ['issue_id' => $other->id] + $damageData)->assertNotFound();
        $this->postJson("$base/damage", ['incident_on' => $this->yesterday] + $damageData)->assertUnprocessable();
        $this->postJson("$base/damage", ['incident_on' => $this->future()] + $damageData)->assertUnprocessable();
        $damage = $this->postJson("$base/damage", $damageData)->assertCreated()->json('id');
        $this->postJson("$base/damage", $damageData)->assertUnprocessable();
        self::assertFalse($site->refresh()->production_ready);
        $this->postJson("$base/production-readiness", [
            'ready' => true, 'readiness_version' => $site->readiness_version, 'findings' => 'Still damaged',
        ])->assertUnprocessable()->assertSee('Clear the site damage');
        $this->getJson($this->siteUrl($project))->assertOk()->assertJsonFragment(['id' => $site->id, 'damaged' => true]);
        self::assertSame(ProjectUnitStatus::Planned, $first->refresh()->status);
        self::assertSame(ProjectUnitStatus::Planned, $second->refresh()->status);
        self::assertSame(ProductionCycleStatus::Growing, $growing->refresh()->status);
        $this->postJson("$unit/inspections", $beforeDamage)->assertCreated()->assertExactJson(['id' => $priorInspection]);
        self::assertSame(ProjectUnitStatus::Planned, $second->refresh()->status);

        $newStock = fn () => $stocking->record($treasurer, $project, $second, $input, $this->today, 10, 'New');
        $register = fn () => $stocking->register($this->fo, $project, $second, $this->today, 10, 'Existing', ProjectFundingSource::Saad);
        $this->denies($newStock);
        $this->denies($register);
        $undamagedCycle = $stocking->record($treasurer, $project, $unaffected, $input, $this->today, 10, 'Undamaged site');
        self::assertSame(ProductionCycleStatus::Growing, $undamagedCycle->status);
        app(Harvests::class)->record($treasurer, $project, $growing, ProjectHarvestKind::Partial, $this->today, 1);
        self::assertSame(ProductionCycleStatus::Growing, $growing->refresh()->status);

        app(ProjectStatusTransitions::class)->suspend($this->admin, $project, 'Storm review', $this->today);
        $this->getJson($this->siteUrl($project).'?workspace=1')->assertOk()->assertJsonPath('manage_damage', true);
        $inspection = ['inspected_on' => $this->today, 'findings' => 'Mooring repaired', 'operation_key' => (string) Str::uuid()];
        $this->postJson("$unit/inspections", $inspection)->assertUnprocessable();
        $this->postJson("$base/installations/start", ['event_on' => $this->today, 'fallback_reason' => 'Away'])->assertGone();
        $this->postJson("$base/units", ['label' => 'New', 'unit_type' => 'cage'])->assertUnprocessable();
        $clearance = $inspection + ['damage_id' => $damage, 'satisfactory' => true];
        $this->actingAs($this->admin)->postJson("$base/damage/clear", ['satisfactory' => false] + $clearance)
            ->assertUnprocessable()->assertJsonValidationErrors('satisfactory');
        $this->postJson("$base/damage/clear", ['damage_id' => Str::uuid7()->toString()] + $clearance)->assertUnprocessable();
        $this->postJson("$base/damage/clear", ['inspected_on' => $this->yesterday] + $clearance)->assertUnprocessable();
        $this->postJson("$base/damage/clear", $clearance)->assertNoContent();
        $this->postJson("$base/damage/clear", $clearance)->assertUnprocessable();
        $this->getJson("$base/damage")->assertOk()->assertJsonPath('data.0.cleared_by', $this->admin->id)
            ->assertJsonPath('data.0.cleared_on', $this->today);
        self::assertSame(ProjectStatus::Suspended, $project->refresh()->workflow_status);
        self::assertSame(ProjectUnitStatus::Planned, $second->refresh()->status);

        $statuses = app(ProjectStatusTransitions::class);
        $statuses->resume($this->admin, $project, 'Repair reviewed', $this->today, reviewed: true);
        $this->denies($newStock);
        $this->denies($register);
        $statuses->suspend($this->admin, $project, 'Review', $this->today);
        $secondIssue = app(Issues::class)->report($this->secretary, $project, 'site', 'New damage', $this->today, 'Damage', ['site_id' => $site]);
        $newDamage = $this->postJson("$base/damage", ['issue_id' => $secondIssue->id] + $damageData)->assertCreated()->json('id');
        $this->postJson("$base/damage/clear", $clearance)->assertUnprocessable();
        $this->actingAs($this->fo)->postJson("$base/damage/clear", ['damage_id' => $newDamage] + $clearance)->assertNoContent();
        $this->postJson("$unit/inspections", $inspection)->assertCreated();
        self::assertSame(ProjectUnitStatus::Ready, $second->refresh()->status);
        self::assertSame(ProjectStatus::Suspended, $project->refresh()->workflow_status);
        self::assertSame(ProductionCycleStatus::Growing, $growing->refresh()->status);
    }

    public function test_site_http_completed_projects_remain_read_only_and_legacy_writes_are_gone(): void
    {
        $project = $this->approve();
        $site = $this->pin($project);
        $base = $this->siteUrl($project, $site->id);
        $unit = $this->actingAs($this->fo)->postJson("$base/units", ['label' => 'Cage', 'unit_type' => 'cage'])
            ->assertCreated()->json('id');
        $issue = app(Issues::class)->report($this->fo, $project, 'site', 'Storm', $this->today, 'Damage', ['site_id' => $site]);
        $this->actingAs($this->secretary)->putJson("$base/installation", ['installation_started_on' => $this->today])->assertGone();
        $this->actingAs($this->fo)->patchJson("$base/readiness", ['readiness' => 'ready'])->assertGone();
        $this->putJson($base, ['longitude' => 124.1])->assertGone();
        $this->deleteJson($base)->assertGone();
        self::assertNull($site->refresh()->archived_at);
        self::assertSame(0, $site->installations()->count());
        self::assertEquals(123.95, $site->longitude);

        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->getJson($this->siteUrl($project).'?workspace=1')->assertOk()
            ->assertJsonPath('damage_history', true)->assertJsonPath('manage_damage', false);
        $this->getJson("$base/units")->assertOk()->assertJsonPath('data.0.id', $unit);
        $this->getJson("$base/units/$unit/inspections")->assertOk();
        $this->postJson("$base/units/$unit/inspections", [
            'inspected_on' => $this->today, 'findings' => 'Good', 'operation_key' => (string) Str::uuid(),
        ])->assertUnprocessable();
        $this->postJson("$base/damage", ['issue_id' => $issue->id, 'incident_on' => $this->today, 'findings' => 'Storm'])
            ->assertUnprocessable();
        $this->actingAs($this->secretary)->postJson("$base/installations/start", ['event_on' => $this->today])->assertGone();
        $this->actingAs($this->fo)->postJson("$base/production-readiness", [
            'ready' => true, 'readiness_version' => 0, 'findings' => 'Completed project',
        ])->assertUnprocessable();
        $this->actingAs($this->admin)->patchJson("$base/publication", ['published' => true, 'checked_on' => $this->today])->assertUnprocessable();
        $this->patchJson("$base/publication", ['published' => false])->assertUnprocessable();
    }

    public function test_site_http_failed_audit_rolls_back_damage_and_readiness_without_exposing_sql(): void
    {
        [$project, , $unit, , , $site] = $this->production();
        $issue = app(Issues::class)->report($this->fo, $project, 'site', 'Storm', $this->today, 'Damage', ['site_id' => $site]);
        $url = $this->siteUrl($project, $site->id).'/damage';
        $auditCount = ProjectAuditLog::query()->where('project_id', $project->id)->count();
        $failAudit = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $audit) use (&$failAudit): void {
            if ($failAudit && $audit->action === 'unit_readiness_revoked') {
                $audit->actor_id = Str::uuid7()->toString();
            }
        });
        $payload = ['issue_id' => $issue->id, 'incident_on' => $this->today, 'findings' => 'Storm'];
        $response = $this->actingAs($this->fo)->postJson($url, $payload)->assertInternalServerError()
            ->assertJsonPath('message', 'The project site request could not be completed.')
            ->assertJsonStructure(['message', 'request_id'])->assertJsonMissingPath('exception');
        self::assertStringNotContainsString('SQLSTATE', $response->getContent());
        self::assertSame(0, ProjectSiteDamage::query()->where('site_id', $site->id)->count());
        self::assertSame($auditCount, ProjectAuditLog::query()->where('project_id', $project->id)->count());
        self::assertTrue($site->refresh()->production_ready);
        self::assertSame(1, $site->readiness_version);
        self::assertSame(ProjectUnitStatus::Ready, ProjectUnit::query()->findOrFail($unit->id)->status);

        $failAudit = false;
        $this->postJson($url, $payload)->assertCreated();
        self::assertSame(ProjectUnitStatus::Planned, $unit->refresh()->status);
    }

    public function test_site_and_inspection_operations_replay_after_rollback_and_lost_success(): void
    {
        $project = $this->approve();
        $sites = $this->siteUrl($project);
        $pin = ['name' => 'Retry site', 'barangay_id' => $this->barangay->id, 'longitude' => 123.95, 'latitude' => 10.3];
        $this->actingAs($this->fo)->postJson($sites, $pin)->assertUnprocessable()->assertJsonValidationErrors('operation_key');
        $this->postJson($sites, $pin + ['operation_key' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('operation_key');
        $pin['operation_key'] = (string) Str::uuid();
        $failAction = 'site_pin_placed';
        ProjectAuditLog::creating(function (ProjectAuditLog $audit) use (&$failAction): void {
            if ($audit->action === $failAction) {
                $audit->actor_id = Str::uuid7()->toString();
            }
        });

        $this->actingAs($this->fo)->postJson($sites, $pin)->assertInternalServerError()
            ->assertJsonMissingPath('exception');
        $this->getJson($sites)->assertOk()->assertJsonCount(0, 'data');
        $failAction = null;
        $site = $this->postJson($sites, $pin + ['recorded_by' => $this->admin->id])->assertCreated()->json('id');
        self::assertSame($this->fo->id, DB::table('project_sites')->where('id', $site)->value('recorded_by'));
        $this->postJson($sites, [
            'operation_key' => strtoupper($pin['operation_key']), 'name' => 'Retry   site',
            'barangay_id' => (string) $this->barangay->id, 'longitude' => '123.950', 'latitude' => '10.300',
        ])->assertCreated()->assertExactJson(['id' => $site]);
        $this->postJson($sites, ['name' => 'Changed'] + $pin)->assertUnprocessable()->assertJsonValidationErrors('operation_key');
        $this->getJson($sites)->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.operation_key');
        self::assertSame(1, ProjectAuditLog::query()->where('project_id', $project->id)->where('action', 'site_pin_placed')->count());

        $anotherPin = ['operation_key' => (string) Str::uuid()] + $pin;
        $anotherSite = $this->postJson($sites, $anotherPin)->assertCreated()->json('id');
        self::assertNotSame($site, $anotherSite);
        $this->postJson($sites, $anotherPin)->assertCreated()->assertExactJson(['id' => $anotherSite]);
        $this->postJson($sites, $pin)->assertCreated()->assertExactJson(['id' => $site]);

        $units = "$sites/$site/units";
        $unit = $this->postJson($units, ['label' => 'Retry cage', 'unit_type' => 'Cage'])->assertCreated()->json('id');
        $this->postJson($units, ['label' => 'Second retry cage', 'unit_type' => 'Cage'])->assertCreated();
        $this->getJson($units)->assertOk()->assertJsonCount(2, 'data');
        $inspection = "$units/$unit/inspections";
        $decision = ['inspected_on' => $this->today, 'findings' => 'Cage is sound'];
        $this->postJson($inspection, $decision)->assertUnprocessable()->assertJsonValidationErrors('operation_key');
        $this->postJson($inspection, $decision + ['operation_key' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('operation_key');
        $decision['operation_key'] = (string) Str::uuid();

        $failAction = 'unit_inspected';
        $this->postJson($inspection, $decision)->assertInternalServerError()->assertJsonMissingPath('exception');
        $this->getJson($units)->assertOk()->assertJsonFragment(['id' => $unit, 'status' => 'planned']);
        $this->getJson($inspection)->assertOk()->assertJsonCount(0, 'data');
        $failAction = null;
        $first = $this->postJson($inspection, $decision)->assertCreated()->json('id');
        $this->postJson($inspection, ['findings' => 'Cage   is sound'] + $decision)->assertCreated()->assertExactJson(['id' => $first]);
        $this->postJson($inspection, ['findings' => 'Changed'] + $decision)->assertUnprocessable()->assertJsonValidationErrors('operation_key');
        $this->getJson($inspection)->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.request_fingerprint');
        self::assertSame(1, ProjectAuditLog::query()->where('record_id', $unit)->where('action', 'unit_inspected')->count());
        $again = ['operation_key' => (string) Str::uuid(), 'findings' => 'Second inspection'] + $decision;
        $second = $this->postJson($inspection, $again)->assertCreated()->json('id');
        self::assertNotSame($first, $second);
        $this->postJson($inspection, $decision)->assertCreated()->assertExactJson(['id' => $first]);
        $this->getJson($inspection)->assertOk()->assertJsonCount(2, 'data')->assertJsonFragment(['id' => $second, 'status' => 'ready']);
        self::assertSame('Second inspection', ProjectUnit::findOrFail($unit)->inspection_findings);
        $this->getJson($sites)->assertOk()->assertJsonCount(2, 'data');
        foreach (['site_pin_placed', 'unit_inspected'] as $action) {
            self::assertSame(2, ProjectAuditLog::query()->where('project_id', $project->id)->where('action', $action)->count());
        }

        $this->postJson("$sites/$anotherSite/units/$unit/inspections", $decision)->assertNotFound();
        $foreignAssociation = Association::query()->visibleTo($this->otherSecretary)->sole();
        $foreign = app(ApprovalImport::class)->import($this->admin, $foreignAssociation, $this->commodity, $this->pdf('retry foreign'), $this->review());
        DB::table('field_assignments')->where('association_id', $foreign->association_id)->whereNull('ends_on')
            ->update(['field_officer_id' => $this->formerFo->id]);
        $foreignSites = $this->siteUrl($foreign);
        $this->postJson($foreignSites, $pin)->assertForbidden();
        $this->postJson("$foreignSites/$site/units/$unit/inspections", $decision)->assertNotFound();
        $this->actingAs($this->otherSecretary)->postJson($sites, $pin)->assertForbidden();
        $this->postJson($inspection, $decision)->assertNotFound();
        $this->actingAs($this->admin)->postJson($inspection, $decision)->assertForbidden();

        $this->actingAs($this->fo);
        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->postJson($sites, $pin)->assertCreated()->assertExactJson(['id' => $site]);
        $this->postJson($inspection, $decision)->assertCreated()->assertExactJson(['id' => $first]);
        $this->postJson($sites, ['operation_key' => (string) Str::uuid()] + $pin)->assertUnprocessable()->assertJsonValidationErrors('site');
        $this->postJson($inspection, ['operation_key' => (string) Str::uuid()] + $decision)->assertUnprocessable()->assertJsonValidationErrors('site');
        DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on')
            ->update(['field_officer_id' => $this->formerFo->id]);
        $this->postJson($sites, $pin)->assertForbidden();
        $this->postJson($inspection, $decision)->assertNotFound();
    }

    public function test_site_and_inspection_database_guards_preserve_unkeyed_history(): void
    {
        [$project, , $unit, , , $site] = $this->production();
        $pin = DB::table('project_sites')->where('id', $site->id);
        $inspection = DB::table('project_unit_inspections')->where('unit_id', $unit->id);
        self::assertNull((clone $pin)->sole(['operation_key'])->operation_key);
        self::assertNull((clone $inspection)->sole(['operation_key'])->operation_key);
        $key = (string) Str::uuid();
        $fingerprint = str_repeat('a', 64);

        foreach ([
            [$pin, ['request_fingerprint' => $fingerprint], 'project_sites_operation_metadata_check'],
            [$pin, ['operation_key' => $key, 'request_fingerprint' => $fingerprint], 'project_sites_operation_metadata_check'],
            [$pin, ['operation_key' => $key, 'recorded_by' => $this->fo->id], 'project_sites_operation_metadata_check'],
            [$inspection, ['request_fingerprint' => $fingerprint], 'project_unit_inspections_operation_metadata_check'],
            [$inspection, ['operation_key' => $key], 'project_unit_inspections_operation_metadata_check'],
        ] as [$record, $changes, $constraint]) {
            try {
                DB::transaction(fn () => (clone $record)->update($changes));
                self::fail('Incomplete operation metadata was accepted.');
            } catch (QueryException $exception) {
                self::assertSame('23514', $exception->errorInfo[0]);
                self::assertStringContainsString($constraint, $exception->errorInfo[2]);
            }
        }

        self::assertNull($pin->sole(['request_fingerprint'])->request_fingerprint);
        self::assertNull($inspection->sole(['request_fingerprint'])->request_fingerprint);
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
    }

    public function test_map_explorer_filters_and_private_gis_creation_use_current_scope(): void
    {
        $project = $this->approve();
        $this->actingAs($this->fo)->get(route('gis.index', ['project' => $project, 'mode' => 'add']))
            ->assertOk()->assertSee('operation_key')->assertSee('Save private pin');
        $data = ['operation_key' => (string) Str::uuid(), 'name' => 'Private map site',
            'longitude' => 123.95, 'latitude' => 10.3, 'barangay_id' => $this->barangay->id];
        $store = $this->siteUrl($project).'?workspace=gis';
        $this->post($store, $data)->assertRedirect();
        $site = $project->sites()->sole();
        $this->post($store, $data)->assertRedirect(route('gis.locations.show', $site));
        self::assertNull($site->published_at);
        $this->actingAs($this->admin)->get(route('admin.projects.sites', $project))->assertOk()
            ->assertSee('operation_key')->assertSee('View on Project Map')->assertDontSee('Edit pin');
        $this->get(route('admin.projects.sites', ['project' => $project, 'edit' => $site->id]))
            ->assertRedirect(route('project-map.locations.show', $site));
        $this->actingAs($this->fo)->get(route('gis.locations.show', $site).'?mode=edit')->assertOk()
            ->assertDontSee('Edit pin')->assertSee('checked_on');
        $filters = ['q' => $this->association->name, 'species' => $this->commodity->name,
            'system' => $project->production_system, 'area' => $this->barangay->municipality_id];
        $this->get(route('project-map.index', $filters))->assertOk()->assertSee($site->name);
        foreach (['species', 'system'] as $key) {
            $this->get(route('project-map.index', [$key => 'Other'] + $filters))->assertOk()->assertDontSee($site->name);
        }
        $this->actingAs($this->formerSecretary)->get(route('member.project-map.index', $filters))
            ->assertOk()->assertDontSee($site->name)->assertDontSee($project->project_name);
        app(Sites::class)->publish($this->admin, $project, $site, $this->today);
        $this->get(route('member.project-map.index', $filters))->assertOk()->assertSee($site->name);
        $this->get(route('member.project-status.locations.show', $site))->assertOk()->assertSee('How to get there');
        config(['services.mapbox.public_token' => 'sk.invalid.private', 'services.mapbox.directions_token' => 'pk.server.only']);
        $this->get('/map')->assertOk()->assertDontSee('sk.invalid.private')->assertDontSee('pk.server.only');
        $this->actingAs($this->admin)->get(route('project-map.locations.show', $site))->assertOk()
            ->assertDontSee('sk.invalid.private')->assertDontSee('pk.server.only')->assertSee('Unpublish Site');
    }

    public function test_map_directions_recheck_publication_membership_and_assignment_before_routing(): void
    {
        $project = $this->approve();
        $site = $this->pin($project);
        $public = route('public.project-sites.route', $site);
        $staff = route('project-map.route', $site);
        $member = route('member.project-map.route', $site);
        $data = ['longitude' => 123.9494, 'latitude' => 10.3103, 'mode' => 'drive'];
        config(['services.mapbox.directions_token' => 'pk.test.synthetic']);
        Http::preventStrayRequests();
        Http::fake(['api.mapbox.com/*' => Http::response($this->providerRoute())]);
        $this->postJson('/map/project-sites/7/route', $data)->assertNotFound();
        $this->postJson($public, ['mode' => 'boat', 'latitude' => 100, 'longitude' => -190])
            ->assertUnprocessable()->assertJsonValidationErrors(['mode', 'latitude', 'longitude']);
        $this->postJson($public, $data)->assertNotFound();
        $this->postJson($staff, $data)->assertUnauthorized();
        $this->actingAs($this->formerFo)->postJson($staff, $data)->assertNotFound();
        $this->actingAs($this->secretary)->postJson($staff, $data)->assertForbidden();
        $this->postJson($member, $data)->assertNotFound();
        Http::assertNothingSent();
        $this->actingAs($this->fo)->postJson($staff, $data)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->admin)->postJson($staff, $data)->assertOk();
        app(Sites::class)->publish($this->fo, $project, $site, $this->today);
        $this->actingAs($this->otherSecretary)->postJson($member, $data)->assertNotFound();
        $expired = User::factory()->create();
        DB::table('memberships')->insert([
            'id' => Str::uuid7()->toString(), 'association_id' => $project->association_id, 'user_id' => $expired->id,
            'first_name' => 'Synthetic', 'last_name' => 'Former Member',
            'joined_on' => $this->yesterday, 'ended_on' => $this->today,
        ]);
        $this->actingAs($expired)->postJson($member, $data)->assertForbidden();
        $this->actingAs($this->formerSecretary)->postJson($member, $data)->assertOk();
        $this->actingAs($this->secretary)->postJson($member, $data)->assertOk();
        auth('web')->forgetUser();
        $this->postJson($public, $data + ['destination' => [0, 0]])->assertOk()->assertJsonPath('geometry.coordinates.1', [123.95, 10.3]);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/driving/123.9494,10.3103;123.95,10.3'));
        app(Sites::class)->withdraw($this->admin, $project, $site);
        $this->assertDatabaseHas('project_audit_logs', ['record_id' => $site->id, 'action' => 'site_published', 'actor_id' => $this->fo->id]);
        $this->assertDatabaseHas('project_audit_logs', ['record_id' => $site->id, 'action' => 'site_withdrawn', 'actor_id' => $this->admin->id]);
        $this->postJson($public, $data)->assertNotFound();
        $this->actingAs($this->secretary)->postJson($member, $data)->assertNotFound();
        app(Sites::class)->publish($this->admin, $project, $site, $this->today);
        app(ApprovalImport::class)->voidAllocation($this->admin, $project, $this->input($project), 'Final void', $this->today);
        $this->postJson($member, $data)->assertNotFound();
        $this->actingAs($this->fo)->postJson($staff, $data)->assertNotFound();
        $this->postJson($public, $data)->assertNotFound();
        Http::assertSentCount(5);
    }

    public function test_map_directions_preview_walk_partial_endpoint_failure_and_rate_limit(): void
    {
        $project = $this->approve();
        $site = $this->pin($project);
        app(Sites::class)->publish($this->admin, $project, $site, $this->today);
        $url = route('public.project-sites.route', $site);
        $data = ['longitude' => 123.9494, 'latitude' => 10.3103, 'mode' => 'drive'];
        $terminal = [123.9478898, 10.313371];
        Http::preventStrayRequests();
        Http::fake(['api.mapbox.com/*' => Http::sequence()
            ->push($this->providerRoute('walking'))
            ->push(['code' => 'NoSegment'])->push($this->providerRoute('driving', $terminal))
            ->push($this->providerRoute('ferry'))->push(['code' => 'NoRoute'])
            ->push($this->providerRoute('driving', [124.2, 10.5]))->push(['code' => 'NoSegment'])
            ->push(['message' => 'Internal details'], 403)
            ->push(['code' => 'Ok', 'routes' => [[]]])]);
        config(['services.mapbox.directions_token' => null]);
        $this->postJson($url, $data)->assertServiceUnavailable()->assertHeader('Cache-Control', 'no-store, private');
        Http::assertNothingSent();
        config(['services.mapbox.directions_token' => 'pk.test.synthetic']);
        $this->postJson($url, ['mode' => 'walk'] + $data)->assertOk()->assertJsonPath('distance', 1500);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/walking/'));
        $this->postJson($url, $data)->assertOk()->assertJsonPath('partial.site', [123.95, 10.3])
            ->assertJsonPath('geometry.coordinates.1', $terminal)->assertJsonPath('partial.name', 'Cebu-Mactan Ferry Passenger Terminal Building');
        foreach (range(1, 2) as $attempt) {
            $this->postJson($url, $data)->assertUnprocessable()->assertExactJson(['code' => 'no_route']);
        }
        $this->postJson($url, $data)->assertServiceUnavailable()->assertDontSee('Internal details')->assertDontSee('pk.test.synthetic');
        $this->postJson($url, $data)->assertServiceUnavailable();
        config(['services.mapbox.directions_token' => null]);
        foreach (range(1, 3) as $attempt) {
            $this->postJson($url, $data)->assertServiceUnavailable();
        }
        $this->postJson($url, $data)->assertTooManyRequests();
        Http::assertSentCount(9);
    }

    private function providerRoute(string $mode = 'driving', array $end = [123.95, 10.3]): array
    {
        return ['code' => 'Ok', 'routes' => [[
            'geometry' => ['type' => 'LineString', 'coordinates' => [[123.9494, 10.3103], $end]],
            'distance' => 1500,
            'duration' => 420,
            'legs' => [['steps' => [[
                'mode' => $mode,
                'intersections' => [['classes' => []]],
                'distance' => 1500,
                'maneuver' => ['instruction' => 'Continue on the main road'],
            ]]]],
        ]]];
    }

    private function siteUrl(Project $project, ?string $siteId = null): string
    {
        return "/projects/{$project->id}/sites".($siteId === null ? '' : "/$siteId");
    }
}
