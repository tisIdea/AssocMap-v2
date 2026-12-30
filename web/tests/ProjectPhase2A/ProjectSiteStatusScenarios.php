<?php

namespace Tests\ProjectPhase2A;

use App\Models\ProjectHarvestKind;
use App\Models\ProjectIssueSeverity;
use App\Models\ProjectStatus;
use App\Services\Project\ApprovalImport;
use App\Services\Project\Harvests;
use App\Services\Project\Issues;
use App\Services\Project\ProductionCycles;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Sites;
use App\Services\Project\Stocking;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;

trait ProjectSiteStatusScenarios
{
    private function statusPage(array $filters = []): TestResponse
    {
        return $this->get(route('field-officer.project-status.index', $filters + ['view' => 'table']))->assertOk();
    }

    public function test_site_status_rechecks_roles_assignment_options_and_private_site_scope(): void
    {
        $project = $this->approve();
        $admin = route('admin.workspace.monitoring');
        $field = route('field-officer.project-status.index');
        foreach ([$admin, $field] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
        foreach ([$admin, $field] as $url) {
            $this->actingAs($this->secretary)->get($url)->assertForbidden();
        }
        $this->actingAs($this->formerFo)->get($field)->assertForbidden();
        $this->actingAs($this->fo)->get($admin)->assertForbidden();
        $this->statusPage()->assertSee('No project sites are registered');
        $private = $this->pin($project);
        $public = app(Sites::class)->placePin($this->fo, $project, $this->barangay, 'Published farm', 123.94, 10.31);
        app(Sites::class)->publish($this->admin, $project, $public, $this->today);

        foreach ([[$this->fo, $field], [$this->admin, $admin]] as [$actor, $url]) {
            $map = $this->actingAs($actor)->get($url.'?association_id='.$this->association->id)
                ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('data-status-map', false)
                ->assertSee('Table View')->assertDontSee('Add Site')->assertDontSee('data-gis-editor');
            self::assertCount(2, $map->viewData('sites'));
            self::assertSame(123.95, (float) $map->viewData('sites')->firstWhere('id', $private->id)->longitude);
            $response = $this->get($url.'?view=table&association_id='.$this->association->id)
                ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertSee('<h1>Project Site Status</h1>', false)->assertSee($private->name)->assertSee($public->name)
                ->assertSee('No active alerts')->assertDontSee('123.95')->assertDontSee('project-approvals/')
                ->assertDontSee('Publish Site')->assertDontSee('Add Site')->assertDontSee('Edit pin')
                ->assertDontSee('data-project-map')->assertDontSee('>Actions<', false);
            self::assertSame(2, $response->viewData('sites')->total());
            $this->post($url)->assertStatus(405);
        }

        $this->actingAs($this->admin)->get($field)->assertForbidden();
        self::assertFalse($this->admin->can('monitorProduction', $project));
        self::assertTrue($this->fo->can('monitorProduction', $project));
        $this->actingAs($this->fo);
        $this->get(route('field-officer.project-status.locations.show', ['site' => $private, 'page' => 4, 'q' => 'old']))
            ->assertOk()->assertSee($private->name)->assertDontSee($public->name)
            ->assertDontSee('data-latitude')->assertDontSee('data-longitude')->assertDontSee('123.95');
        $this->getJson($field.'?flag=On+Track&status=Unknown&installation[]=test&page=-1')
            ->assertUnprocessable()->assertJsonValidationErrors(['flag', 'status', 'installation', 'page']);
        $this->get($field.'?status=Unknown')->assertRedirect($field)->assertSessionHasErrors('status');
        $this->get($field.'?association_id='.Str::uuid())->assertNotFound();
        $this->get($field.'?municipality_id=99999999')->assertNotFound();

        DB::table('field_assignments')->where('field_officer_id', $this->fo->id)->where('association_id', $this->association->id)
            ->update(['field_officer_id' => $this->formerFo->id]);
        $this->statusPage(['q' => $private->name, 'site' => $private->id])
            ->assertDontSee($this->association->name)->assertDontSee($project->project_code)
            ->assertViewHas('associations', fn ($options) => $options->isEmpty())
            ->assertViewHas('municipalities', fn ($options) => $options->isEmpty())
            ->assertViewHas('sites', fn ($sites) => $sites->total() === 0);
        $this->get($field.'?association_id='.$this->association->id)->assertNotFound();
        $this->get($field)->assertOk()->assertDontSee('123.95')->assertDontSee($private->name)->assertDontSee('data-status-map');
        $this->getJson($field.'?view=edit')->assertUnprocessable()->assertJsonValidationErrors('view');
        $this->get(route('field-officer.project-status.locations.show', $private))->assertNotFound();
        $this->actingAs($this->formerFo)->get($field)->assertOk()->assertSee($private->name);
    }

    public function test_site_status_reports_a_read_failure_without_exposing_query_details(): void
    {
        Exceptions::fake();
        DB::connection()->beforeExecuting(function (string $sql): void {
            if (str_contains($sql, 'join "project_sites"')) {
                throw new QueryException('pgsql', $sql, [], new RuntimeException('Synthetic read failure'));
            }
        });

        $this->actingAs($this->fo)->get(route('field-officer.project-status.index'))
            ->assertStatus(503)->assertSee('Try again')->assertDontSee('Synthetic read failure')
            ->assertDontSee('project_sites')->assertDontSee('No project sites are registered');
        Exceptions::assertReported(QueryException::class);
    }

    public function test_site_status_excludes_archives_and_last_voided_approval(): void
    {
        $project = $this->approve();
        $site = $this->pin($project);
        $this->actingAs($this->fo);
        foreach ([$site, $project] as $record) {
            $record->forceFill(['archived_at' => now()])->save();
            $this->statusPage()->assertDontSee($site->name)->assertViewHas('sites', fn ($sites) => ! $sites->total());
            $record->forceFill(['archived_at' => null])->save();
        }
        DB::beginTransaction();
        DB::statement('SET CONSTRAINTS check_assignment_dates, check_association_dates DEFERRED');
        DB::table('field_assignments')->where('association_id', $this->association->id)->whereNull('ends_on')
            ->update(['ends_on' => $this->future()]);
        $this->association->forceFill(['archived_at' => $this->future().' 12:00:00'])->save();
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->actingAs($this->admin)->get(route('admin.workspace.monitoring'))->assertOk()
            ->assertViewHas('associations', fn ($options) => ! $options->has($this->association->id));
        DB::rollBack();
        $this->actingAs($this->fo);
        $this->statusPage()->assertSee($site->name);
        app(ApprovalImport::class)->voidAllocation($this->admin, $project, $this->input($project), 'Synthetic void', $this->today);
        $this->statusPage()->assertDontSee($site->name)->assertDontSee($this->association->name);
    }

    public function test_site_status_separates_installation_damage_issues_and_project_display_filters(): void
    {
        $project = $this->approve();
        $sites = app(Sites::class);
        $first = $this->pin($project);
        $second = $sites->placePin($this->fo, $project, $this->barangay, 'Sibling site', 123.94, 10.31);
        $third = $sites->placePin($this->fo, $project, $this->barangay, 'Uninstalled site', 123.96, 10.32);
        $project->forceFill(['start_date' => $this->yesterday])->save();
        $this->actingAs($this->fo);
        $this->statusPage(['status' => 'Not Started', 'flag' => 'Delayed Start'])
            ->assertSee('Delayed Start · Project-wide')->assertViewHas('sites', fn ($sites) => $sites->total() === 3);
        $this->legacyInstallation($project, $first, $this->today, $this->today);
        $this->legacyInstallation($project, $second, $this->today);
        $sites->setReadiness($this->fo, $project, $second, true, 0, 'Reviewed');
        $this->statusPage(['status' => 'Not Started'])->assertSee('No sites match');
        $this->statusPage(['flag' => 'Delayed Start'])->assertSee('No sites match');
        $issues = app(Issues::class);
        $issue = $issues->report($this->fo, $project, 'site', 'Private findings', $this->today, 'Synthetic', ['site_id' => $first]);
        $sites->flagDamage($this->fo, $project, $first, $issue, $this->today, 'Storm damage');
        $issues->assess($this->fo, $project, $issue, ProjectIssueSeverity::Critical, 'Repair', 'Recheck');
        $issues->report($this->fo, $project, 'other', 'Project concern', $this->today, 'Synthetic');
        $page = $this->statusPage(['status' => 'In Preparation'])->assertDontSee('Private findings');
        $rows = $page->viewData('sites')->getCollection()->keyBy('id');
        self::assertCount(3, $rows);
        self::assertSame(1, $page->viewData('stats')->damaged);
        self::assertSame(3, $page->viewData('stats')->attention);
        self::assertSame(['Critical Issue · Admin review required', 'Unresolved Issue · Project-wide'], $rows[$first->id]->flags);
        self::assertSame(['Unresolved Issue · Project-wide'], $rows[$second->id]->flags);
        self::assertSame('Ready', $rows[$second->id]->condition);
        self::assertSame('Damaged', $rows[$first->id]->condition);
        self::assertSame('In Preparation', $rows[$third->id]->status);
        self::assertSame('Not Ready', $rows[$third->id]->condition);
        self::assertSame(1, $page->viewData('stats')->ready);
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
        foreach (['Completed' => $first, 'In Progress' => $second, 'Not Started' => $third] as $progress => $site) {
            $row = $this->statusPage(['installation' => $progress])->viewData('sites')->sole();
            self::assertSame($site->id, $row->id);
            self::assertSame($progress, $row->installation);
        }
        $filters = ['municipality_id' => $this->barangay->municipality_id, 'association_id' => $this->association->id,
            'status' => 'In Preparation', 'installation' => 'Completed', 'condition' => 'Damaged', 'flag' => 'Critical Issue', 'q' => 'actual'];
        $filtered = $this->statusPage($filters)->assertSee('Reset Filters')->assertDontSee($second->name);
        self::assertSame($first->id, $filtered->viewData('sites')->sole()->id);
        self::assertSame(1, $filtered->viewData('stats')->attention);
        $issues->resolve($this->fo, $project, $issue, $this->today, 'Repair reported');
        $this->statusPage(['flag' => 'Critical Issue'])->assertSee('No sites match');
        $this->statusPage(['condition' => 'Damaged'])->assertSee($first->name)->assertDontSee($second->name);
        $this->statusPage(['condition' => 'Ready'])->assertDontSee($first->name)->assertSee($second->name);
        $sites->clearDamage($this->fo, $project, $first, $this->today, 'Inspected');
        $this->statusPage(['condition' => 'Damaged'])->assertSee('No sites match');
        app(ProjectStatusTransitions::class)->suspend($this->admin, $project, 'Review', $this->today);
        $this->statusPage(['status' => 'Suspended'])->assertSee($first->name)->assertSee($second->name);
    }

    public function test_site_status_deadlines_follow_manila_adjustments_partial_harvest_and_issue_links(): void
    {
        [$project, $input, $first, $treasurer, $second, $site] = $this->production();
        $sibling = app(Sites::class)->placePin($this->fo, $project, $this->barangay, 'Other farm', 123.98, 10.37);
        $plans = app(ProductionCycles::class);
        $plans->defaults($this->admin, $project, null, null, 2);
        $stock = app(Stocking::class);
        $early = $stock->record($treasurer, $project, $first, $input, $this->yesterday, 30, 'First');
        $later = $stock->record($treasurer, $project, $second, $input, $this->yesterday, 40, 'Second');
        $this->actingAs($this->fo);
        self::assertNull(config('project-workflow.harvest_due_soon_days'));
        self::assertNull(config('project-workflow.graduation_thresholds.self_funded_share_percent'));
        $this->statusPage()->assertSee('No active alerts')->assertDontSee('Harvest Due Soon')
            ->assertDontSee('On Track')->assertDontSee('Eligible for Review');
        $plans->adjust($this->fo, $project, $early, 'Private adjustment', days: 1);
        $harvests = app(Harvests::class);
        $harvests->record($treasurer, $project, $early, ProjectHarvestKind::Partial, $this->today, 5);
        $issues = app(Issues::class);
        $critical = $issues->report($this->fo, $project, 'production', 'Unit concern', $this->today, 'Synthetic', ['cycle_id' => $early]);
        $issues->assess($this->fo, $project, $critical, ProjectIssueSeverity::Critical, 'Inspect', 'Report');
        // Exercise older records with only the original link, before parent propagation.
        $critical->forceFill(['unit_id' => null, 'site_id' => null])->save();
        $unitIssue = $issues->report($this->fo, $project, 'other', 'Other concern', $this->today, 'Synthetic', ['unit_id' => $second]);
        $unitIssue->forceFill(['site_id' => null])->save();
        $midnight = Carbon::parse($this->today, 'Asia/Manila')->addDay()->utc();
        $this->travelTo($midnight->copy()->subSecond());
        self::assertSame('Harvest Due Today', $plans->monitoring($early->refresh())['schedule']);
        $this->statusPage(['flag' => 'Harvest Overdue'])->assertSee('No sites match');
        $this->statusPage(['flag' => 'Harvest Due Today'])->assertSee($site->name)->assertDontSee($sibling->name);
        $this->travelTo($midnight);
        self::assertSame('Overdue', $plans->monitoring($early)['schedule']);
        $this->actingAs($this->admin);
        $map = $this->get(route('admin.workspace.monitoring', ['association_id' => $this->association->id, 'status' => 'Ongoing']))
            ->assertOk()->assertDontSee('Private adjustment')->assertDontSee('stocked_count')->assertDontSee('expected_kg');
        $pins = $map->viewData('sites')->keyBy('id');
        self::assertSame(['danger', 'warning', 'today', 'overdue'], $pins[$site->id]->icons);
        self::assertSame([], $pins[$sibling->id]->icons);
        $page = $this->get(route('admin.workspace.monitoring', ['view' => 'table', 'association_id' => $this->association->id, 'status' => 'Ongoing']))
            ->assertOk()->assertDontSee('Private adjustment')->assertDontSee('Unit concern')->assertDontSee('stocked_count')
            ->assertDontSee('expected_kg')->assertDontSee('Record harvest');
        $rows = $page->viewData('sites')->getCollection()->keyBy('id');
        self::assertCount(2, $rows);
        self::assertSame(1, $page->viewData('stats')->attention);
        self::assertSame([], $rows[$sibling->id]->flags);
        self::assertSame(['Critical Issue · Admin review required', 'Harvest Overdue', 'Harvest Due Today', 'Unresolved Issue'], $rows[$site->id]->flags);
        $this->getJson($this->productionUrl($project)."/cycles/{$early->id}/monitoring")->assertForbidden();
        $this->actingAs($this->fo);
        foreach (['Harvest Overdue', 'Harvest Due Today', 'Unresolved Issue', 'Critical Issue'] as $flag) {
            self::assertSame($site->id, $this->statusPage(['flag' => $flag])->viewData('sites')->sole()->id);
        }
        $harvests->record($treasurer, $project, $early, ProjectHarvestKind::Final, $this->today, 2);
        $loss = $issues->report($treasurer, $project, 'production_loss', 'Lost', $this->today, 'Synthetic', ['cycle_id' => $later]);
        $this->confirmRemaining($later, $loss->id);
        $transitions = app(ProjectStatusTransitions::class);
        $this->denies(fn () => $transitions->complete($this->admin, $project, 'Graduated', $this->today, true), 'open issues');
        $issues->resolve($this->fo, $project, $critical, $this->today, 'Inspection complete');
        $issues->assess($this->fo, $project, $unitIssue, ProjectIssueSeverity::Low, 'Inspect', 'Verify');
        $issues->resolve($this->fo, $project, $unitIssue, $this->today, 'Verified');
        $this->denies(fn () => $transitions->complete($this->admin, $project, 'Graduated', $this->today, true), 'confirmed loss');
        $transitions->complete($this->admin, $project, 'Graduated', now('Asia/Manila')->toDateString(), true);
        $this->statusPage(['status' => 'Completed'])->assertSee($site->name)->assertSee($sibling->name);
        foreach (['Harvest Overdue', 'Harvest Due Today'] as $flag) {
            $this->statusPage(['flag' => $flag])->assertSee('No sites match');
        }
    }

    public function test_site_status_ignores_voided_and_unscheduled_cycles(): void
    {
        [$project, $input, $first, $treasurer, $second] = $this->production();
        $stock = app(Stocking::class);
        $stock->record($treasurer, $project, $first, $input, $this->yesterday, 30, 'No schedule');
        app(ProductionCycles::class)->defaults($this->admin, $project, null, null, 1);
        $void = $stock->record($treasurer, $project, $second, $input, $this->yesterday, 40, 'Wrong date');
        $stock->void($this->admin, $project, $void, 'Wrong date');
        $this->actingAs($this->fo);
        self::assertSame([], $this->statusPage()->viewData('sites')->sole()->flags);
    }

    public function test_site_status_search_pagination_and_totals_are_read_only_and_distinct(): void
    {
        $project = $this->approve();
        $this->actingAs($this->fo);
        for ($number = 1; $number <= 27; $number++) {
            $site = app(Sites::class)->placePin($this->fo, $project, $this->barangay, sprintf('Farm %02d', $number), 123.91, 10.3);
        }
        $sites = app(Sites::class);
        $this->legacyInstallation($project, $site, $this->today);
        $issues = app(Issues::class);
        $issue = $issues->report($this->fo, $project, 'site', 'Private damage', $this->today, 'Synthetic', ['site_id' => $site]);
        $sites->flagDamage($this->fo, $project, $site, $issue, $this->today, 'Synthetic');
        DB::enableQueryLog();
        $first = $this->statusPage(['q' => 'farm', 'status' => 'In Preparation'])->assertSee('Farm 01')->assertDontSee('Farm 27');
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();
        self::assertFalse($queries->contains(fn ($sql) => preg_match('/^\s*(insert|update|delete)\b/i', $sql)));
        self::assertCount(4, $queries->filter(fn ($sql) => str_contains($sql, 'join "project_sites"')));
        $records = $first->viewData('sites');
        self::assertCount(25, $records);
        self::assertSame(27, $records->total());
        $map = $this->statusPage(['view' => 'map', 'q' => 'farm', 'status' => 'In Preparation', 'page' => 2]);
        self::assertCount(27, $map->viewData('sites'));
        self::assertSame(27, substr_count($map->getContent(), 'data-site="'));
        $pin = $this->statusPage(['view' => 'map', 'condition' => 'Damaged'])->viewData('sites')->sole();
        self::assertSame($site->id, $pin->id);
        self::assertSame(['danger', 'warning'], $pin->icons);
        self::assertSame(1, $first->viewData('stats')->damaged);
        self::assertSame(1, $first->viewData('stats')->attention);
        self::assertStringContainsString('q=farm', $records->nextPageUrl());
        $this->get($records->nextPageUrl())->assertOk()->assertSee('Farm 27')->assertDontSee('Farm 25');
        self::assertSame($site->id, $this->statusPage(['condition' => 'Damaged'])->viewData('sites')->sole()->id);
        self::assertSame(26, $this->statusPage(['condition' => 'Not Ready'])->viewData('sites')->total());
        self::assertSame(0, $this->statusPage(['condition' => 'Ready'])->viewData('sites')->total());
        foreach ([$project->project_name, $project->project_code, $this->association->name, $this->barangay->name, $this->barangay->municipality->name] as $term) {
            self::assertSame(27, $this->statusPage(['q' => $term])->viewData('sites')->total());
        }
        $this->statusPage(['q' => 'missing'])->assertSee('No sites match these filters.');
        self::assertSame(27, $this->statusPage()->viewData('sites')->total());
    }
}
