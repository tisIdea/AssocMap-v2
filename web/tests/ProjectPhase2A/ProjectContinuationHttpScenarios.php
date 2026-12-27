<?php

namespace Tests\ProjectPhase2A;

use App\Models\AccountRole;
use App\Models\Membership;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectIssue;
use App\Models\ProjectPhoto;
use App\Models\ProjectStatus;
use App\Models\ProjectUnitStatus;
use App\Services\Project\ApprovalImport;
use App\Services\Project\Harvests;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Sites;
use App\Services\Project\Stocking;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;

trait ProjectContinuationHttpScenarios
{
    public function test_phase_5e_issue_workspace_projects_only_scoped_references_and_private_downloads(): void
    {
        [$project, , $unit, $treasurer, , $site] = $this->production();
        $cycle = app(Stocking::class)->register($this->fo, $project, $unit, $this->today, 25, 'Existing stock', ProjectFundingSource::Saad);
        $harvest = app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Partial, $this->today, 20);
        $base = "/projects/{$project->id}";
        $sale = $this->actingAs($treasurer)->postJson($this->financeHarvestUrl($project, $harvest).'/sales', $this->salePayload('5'))
            ->assertCreated()->json('id');
        $issue = $this->post("$base/issues", $this->issuePayload() + ['sale_id' => $sale, 'photos' => [$this->issuePhoto()]], ['Accept' => 'application/json'])
            ->assertCreated()->json('id');
        $photo = ProjectPhoto::query()->where('issue_id', $issue)->sole();
        $member = route('member.projects.show', ['project' => $project, 'tab' => 'issues', 'issue' => $issue]);
        $staff = route('field-officer.projects.show', ['project' => $project, 'tab' => 'issues', 'issue' => $issue]);
        $download = route('projects.issues.evidence', [$project, $issue, $photo]);

        $this->actingAs($this->secretary)->getJson("$base/issues?reference=sale_id")->assertOk()->assertExactJson(['data' => [], 'has_more' => false]);
        $this->getJson("$base/issues?reference=cycle_id")->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.0.id', $cycle->id)
            ->assertJsonPath('data.0.label', $site->name.' · '.$unit->label.' · Cycle 1 · '.now('Asia/Manila')->format('M j, Y'));
        $this->getJson("$base/issues?reference=anything")->assertUnprocessable();
        $this->get($member)->assertOk()->assertSee('Awaiting assessment')->assertDontSee($sale)
            ->assertDontSee($download)->assertDontSee('data-continuation-open="assess"', false);
        $this->actingAs($this->otherSecretary)->getJson("$base/issues?reference=cycle_id")->assertNotFound();
        $this->actingAs($this->fo)->getJson("$base/issues?reference=sale_id")->assertOk()->assertJsonPath('data.0.id', $sale)
            ->assertJsonMissingPath('data.0.gross_revenue');
        $this->get($staff)->assertOk()->assertSee($download)->assertDontSee($photo->path)
            ->assertSee('data-continuation-open="assess"', false)->assertDontSee('data-continuation-open="resolve"', false);
        $this->actingAs($this->admin)->get(route('admin.projects.show', ['project' => $project, 'tab' => 'issues', 'issue' => $issue]))
            ->assertOk()->assertDontSee('data-continuation-open="assess"', false);

        $firstIssue = $project->issues()->findOrFail($issue);
        for ($number = 1; $number <= 25; $number++) {
            $firstIssue->replicate()->forceFill([
                'title' => 'Synthetic issue '.$number,
                'submitted_at' => $firstIssue->submitted_at->copy()->addSeconds($number),
            ])->save();
        }
        $this->getJson("$base/issues?page=2")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $issue);
        $this->actingAs($this->secretary)->get($member.'&page=2')->assertOk()
            ->assertViewHas('records', fn ($records) => $records->currentPage() === 2 && $records->total() === 26)
            ->assertSee('Back to project issues');
    }

    public function test_phase_5e_admin_overview_includes_blockers_outside_the_review_queue_and_safe_audit(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest();
        $base = "/projects/{$project->id}";
        $overview = route('admin.projects.show', $project);
        $this->actingAs($this->admin)->get($overview)->assertOk()->assertSee('Finish all Growing cycles');
        app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Final, $this->today, 10);
        $this->postJson($this->financeHarvestUrl($project, $harvest).'/sales', $this->salePayload('5') + [
            'fallback_reason' => 'Treasurer away', 'fo_unavailable_reason' => 'Field Officer on leave',
        ])->assertCreated();
        $this->get(route('admin.projects.show', ['project' => $project, 'tab' => 'finance', 'finance_view' => 'pending']))
            ->assertOk()->assertSee('No entries are eligible for your review.');
        $this->get($overview)->assertOk()->assertSee('Resolve pending and returned financial entries and change requests')->assertDontSee('Finish all Growing cycles');
        $this->postJson("$base/status/complete", $this->completionPayload($project))->assertUnprocessable();
        $operation = $this->statusPayload($project, 'Review pending entries');
        $this->postJson("$base/status/suspend", $operation)->assertNoContent();
        $this->postJson("$base/status/suspend", $operation)->assertNoContent();
        $this->get($overview.'?audit=1')->assertOk()->assertSee('Review pending entries')
            ->assertDontSee($operation['operation_key'])->assertDontSee('request_fingerprint')->assertDontSee('old_values');
        self::assertSame(1, ProjectAuditLog::query()->where('project_id', $project->id)->where('action', 'project_suspend')->count());
        $this->actingAs($this->fo)->get(route('field-officer.projects.show', ['project' => $project, 'audit' => 1]))->assertForbidden();
    }

    public function test_phase_5e_explicit_graduation_blocks_open_issue_with_unavailable_share(): void
    {
        config(['project-workflow.graduation_thresholds.self_funded_share_percent' => null]);
        $project = $this->approve();
        // Model an existing project with an actual start but no comparable cycle quantities.
        $project->forceFill(['workflow_status' => ProjectStatus::Ongoing, 'actual_start_date' => $this->yesterday])->save();
        $base = "/projects/{$project->id}";
        $issue = $this->actingAs($this->secretary)->postJson("$base/issues", $this->issuePayload())->assertCreated()->json('id');
        $overview = route('admin.projects.show', $project);
        $this->actingAs($this->admin)->getJson("$base/status/eligibility")->assertExactJson([
            'self_funded_share_percent' => null, 'eligible_for_review' => false,
        ]);
        $this->get($overview)->assertOk()->assertSee('Unavailable')
            ->assertSee('Resolve all open issues')->assertSee('Completion blockers');
        $this->postJson("$base/status/complete", $this->completionPayload($project))->assertUnprocessable()->assertSee('Resolve all open issues');
        $this->resolveCompletionIssue($base, $issue);
        $form = $this->completionPayload($project);
        $this->postJson("$base/status/complete", array_diff_key($form, ['bfar_confirmed' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors('bfar_confirmed');
        $this->postJson("$base/status/complete", $form)->assertNoContent();
        $this->get($overview)->assertOk()->assertSee('records are read-only')->assertDontSee('data-continuation-open="complete"', false);
        $this->getJson("$base/issues/$issue")->assertOk()->assertJsonPath('status', 'resolved');
    }

    public function test_issue_http_scope_relationships_and_finance_privacy(): void
    {
        [$project, , $unit, $treasurer, $otherUnit, $site] = $this->production();
        $cycle = app(Stocking::class)->register($this->fo, $project, $unit, $this->today, 25, 'Previously stocked', ProjectFundingSource::Saad);
        $harvest = app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Partial, $this->today, 20);
        $url = "/projects/{$project->id}/issues";
        $sale = $this->actingAs($treasurer)->postJson($this->financeHarvestUrl($project, $harvest).'/sales', $this->salePayload('5'))
            ->assertCreated()->json('id');
        $form = $this->issuePayload() + ['sale_id' => $sale];
        $this->actingAs($this->otherSecretary)->postJson($url, $form)->assertNotFound();
        $this->actingAs($this->secretary)->postJson($url, $form)->assertNotFound();
        $this->actingAs($treasurer)->postJson($url, $form + ['unit_id' => $otherUnit->id])->assertUnprocessable();
        $this->postJson($url, ['incident_on' => $this->yesterday] + $form)->assertUnprocessable();
        $this->postJson($url, ['incident_on' => $this->future()] + $form)->assertUnprocessable();
        $this->postJson($url, ['category' => 'production_loss'] + $form)->assertUnprocessable();
        $this->postJson($url, $form + ['recorded_by' => $this->admin->id, 'severity' => 'critical'])
            ->assertUnprocessable()->assertJsonValidationErrors(['recorded_by', 'severity']);
        $otherAssociation = Membership::query()->where('user_id', $this->otherSecretary->id)->sole()->association;
        $foreign = app(ApprovalImport::class)->import($this->admin, $otherAssociation,
            $this->commodity, $this->pdf('other association'), $this->review());
        $this->postJson($url, $form + ['site_id' => $this->pin($foreign)->id])->assertNotFound();
        $id = $this->postJson($url, $form)->assertCreated()->json('id');
        $this->postJson($url, $form)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson($url, ['title' => 'Changed title'] + $form)->assertUnprocessable();
        $this->getJson("$url/$id")->assertOk()->assertJsonPath('sale_id', $sale)->assertJsonPath('harvest_id', $harvest->id)
            ->assertJsonPath('cycle_id', $cycle->id)->assertJsonPath('unit_id', $unit->id)->assertJsonPath('site_id', $site->id);
        $this->actingAs($this->secretary)->getJson("$url/$id")->assertOk()->assertJsonMissingPath('sale_id')
            ->assertJsonPath('recorded_by', $treasurer->id);
        $this->actingAs($this->otherSecretary)->getJson("$url/$id")->assertNotFound();
        $this->getJson("/projects/{$foreign->id}/issues/$id")->assertNotFound();
        $this->actingAs($this->formerSecretary)->postJson($url, $this->issuePayload())->assertCreated();
        DB::table('memberships')->where('user_id', $this->formerSecretary->id)->update(['ended_on' => $this->today]);
        $this->postJson($url, $this->issuePayload())->assertNotFound();
        $this->actingAs($this->fo)->getJson($url)->assertOk()->assertJsonCount(2, 'data');
        self::assertSame(1, ProjectAuditLog::where('record_id', $id)->where('action', 'issue_reported')->count());
    }

    public function test_issue_http_assessment_resolution_and_damage_are_independent(): void
    {
        [$project, , $unit, , , $site] = $this->production();
        $url = "/projects/{$project->id}/issues";
        $id = $this->actingAs($this->secretary)->postJson($url, ['category' => 'site', 'site_id' => $site->id] + $this->issuePayload())
            ->assertCreated()->json('id');
        $assessment = ['operation_key' => Str::uuid()->toString(), 'severity' => 'critical', 'corrective_action' => 'Repair anchors', 'follow_up' => 'Inspect after repair'];
        $resolution = ['operation_key' => Str::uuid()->toString(), 'resolution' => 'Assessment complete', 'resolved_on' => $this->today];
        $this->postJson("$url/$id/assessment", $assessment)->assertForbidden();
        $this->actingAs($this->admin)->postJson("$url/$id/assessment", $assessment)->assertForbidden();
        $this->actingAs($this->formerFo)->postJson("$url/$id/assessment", $assessment)->assertNotFound();
        $this->actingAs($this->fo)->postJson("$url/$id/resolution", $resolution)->assertUnprocessable();
        $this->postJson("$url/$id/assessment", ['follow_up' => ' '] + $assessment)->assertUnprocessable();
        $this->postJson("$url/$id/assessment", $assessment)->assertNoContent();
        $this->postJson("$url/$id/assessment", $assessment)->assertNoContent();
        $this->getJson("$url/flags")->assertOk()->assertJsonPath('unresolved', true)->assertJsonPath('admin_review', true);
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
        app(Sites::class)->flagDamage($this->fo, $project, $site, ProjectIssue::findOrFail($id), $this->today, 'Storm damage');
        $this->actingAs($this->admin)->postJson("/projects/{$project->id}/status/suspend", $this->statusPayload($project))->assertNoContent();
        $assignment = DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on');
        $assignment->update(['field_officer_id' => $this->formerFo->id]);
        $this->actingAs($this->fo)->postJson("$url/$id/assessment", $assessment)->assertNotFound();
        $this->actingAs($this->formerFo)->postJson("$url/$id/resolution", ['resolved_on' => $this->yesterday] + $resolution)->assertUnprocessable();
        $this->postJson("$url/$id/resolution", $resolution)->assertNoContent();
        $this->postJson("$url/$id/resolution", $resolution)->assertNoContent();
        $this->postJson("$url/$id/resolution", ['resolution' => 'Changed'] + $resolution)->assertUnprocessable();
        $this->postJson("$url/$id/assessment", $assessment)->assertUnprocessable();
        $this->getJson("$url/$id")->assertOk()->assertJsonPath('investigated_by', $this->fo->id)
            ->assertJsonPath('resolved_by', $this->formerFo->id)->assertJsonPath('status', 'resolved');
        $this->getJson("$url/flags")->assertOk()->assertJsonPath('unresolved', false)->assertJsonPath('admin_review', false)
            ->assertJsonPath('damage_issue_ids', [$id]);
        self::assertSame(ProjectStatus::Suspended, $project->refresh()->workflow_status);
        self::assertSame(ProjectUnitStatus::Planned, $unit->refresh()->status);
        self::assertSame(3, ProjectAuditLog::where('record_id', $id)->whereIn('action', ['issue_reported', 'issue_assessed', 'issue_resolved'])->count());
    }

    public function test_issue_http_private_evidence_is_nested_and_retries_reuse_one_upload(): void
    {
        $project = $this->approve();
        $url = "/projects/{$project->id}/issues";
        $form = $this->issuePayload();
        $headers = ['Accept' => 'application/json'];
        $text = UploadedFile::fake()->createWithContent('text.txt', 'plain text');
        $fake = new UploadedFile($text->getPathname(), 'claimed.png', 'image/png', test: true);
        $this->actingAs($this->secretary)->post($url, $form + ['photos' => [$fake]], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('photos.0');
        $oversized = $this->issuePhoto('large')->size(config('project-workflow.evidence_max_kb') + 1);
        $this->post($url, $form + ['photos' => [$oversized]], $headers)->assertUnprocessable()->assertJsonValidationErrors('photos.0');
        $id = $this->post($url, $form + ['photos' => [$this->issuePhoto()]], $headers)->assertCreated()->json('id');
        $this->post($url, $form + ['photos' => [$this->issuePhoto()]], $headers)->assertCreated()->assertJsonPath('id', $id);
        $this->post($url, $form + ['photos' => [$this->issuePhoto('changed')]], $headers)->assertUnprocessable();
        $this->post($url, $this->issuePayload() + ['photos' => [$this->issuePhoto(), $this->issuePhoto()]], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('photos');
        $photo = ProjectPhoto::where('issue_id', $id)->sole();
        $download = "$url/$id/photos/{$photo->id}";
        $this->getJson("$url/$id")->assertOk()->assertJsonPath('photos', []);
        $this->getJson($download)->assertNotFound();
        $this->actingAs($this->otherSecretary)->getJson($download)->assertNotFound();
        $this->actingAs($this->formerFo)->getJson($download)->assertNotFound();
        $this->actingAs($this->fo)->getJson("$url/$id")->assertOk()->assertJsonPath('photos.0.id', $photo->id)
            ->assertJsonMissingPath('photos.0.path');
        $response = $this->get($download)->assertOk()->assertDownload('issue-evidence.png')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
        $expected = $this->issuePhoto();
        self::assertSame(file_get_contents($expected->getPathname()), $response->streamedContent());
        $second = $this->postJson($url, $this->issuePayload())->assertCreated()->json('id');
        $this->getJson("$url/$second/photos/{$photo->id}")->assertNotFound();
        $gallery = "/admin/projects/{$project->id}/photos/{$photo->id}";
        $this->actingAs($this->admin)->getJson($gallery)->assertNotFound();
        $this->patchJson($gallery, ['published' => true])->assertNotFound();
        auth('web')->forgetUser();
        $this->getJson($download)->assertUnauthorized();
        $this->getJson('/map/project-sites.geojson')->assertOk()->assertDontSee($photo->path);
        self::assertCount(1, Storage::disk('local')->allFiles('project-issues'));
    }

    public function test_issue_http_audit_and_storage_failures_roll_back_and_allow_retry(): void
    {
        $project = $this->approve();
        $url = "/projects/{$project->id}/issues";
        $this->actingAs($this->secretary);
        $form = $this->issuePayload();
        $submit = fn () => $this->post($url, $form + ['photos' => [$this->issuePhoto()]], ['Accept' => 'application/json']);
        $disk = Storage::disk('local');
        $failed = Mockery::mock($disk);
        $failed->shouldReceive('putFileAs')->once()->andReturnUsing(function ($folder, $file, $name, $visibility) use ($disk) {
            $disk->putFileAs($folder, $file, $name, $visibility);

            return false;
        });
        Storage::set('local', $failed);
        try {
            $submit()->assertUnprocessable();
        } finally {
            Storage::set('local', $disk);
        }
        $failAudit = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $entry) use ($project, &$failAudit): void {
            if ($failAudit && $entry->project_id === $project->id && $entry->action === 'issue_reported') {
                $entry->actor_id = null;
            }
        });
        $submit()->assertInternalServerError()->assertJsonPath('message', 'The project request could not be completed.');
        self::assertSame([], $disk->allFiles('project-issues'));
        self::assertSame(0, $project->issues()->count());
        $failAudit = false;
        $level = DB::transactionLevel();
        DB::beginTransaction();
        try {
            $id = $submit()->assertCreated()->json('id');
            self::assertCount(1, $disk->allFiles('project-issues'));
        } finally {
            DB::rollBack($level);
        }
        self::assertSame([], $disk->allFiles('project-issues'));
        self::assertSame(0, ProjectAuditLog::where('record_id', $id)->count());
        $retry = $submit()->assertCreated()->json('id');
        self::assertNotSame($id, $retry);
        self::assertSame(1, $project->issues()->count());
    }

    public function test_status_http_suspension_resumption_and_eligibility_follow_stocking_history(): void
    {
        [$project, $input, $unit, $treasurer, $otherUnit, $site] = $this->production();
        app(Sites::class)->recordInstallation($this->secretary, $project, $site, $this->yesterday, false);
        app(Sites::class)->recordInstallation($this->secretary, $project, $site, $this->yesterday, true);
        $url = "/projects/{$project->id}/status";
        $suspend = $this->statusPayload($project);
        $resume = $this->statusPayload($project, 'Reviewed', true);
        $this->actingAs($this->fo)->postJson("$url/suspend", $suspend)->assertForbidden();
        $this->actingAs($this->admin)->getJson("$url/eligibility")->assertExactJson([
            'self_funded_share_percent' => null, 'eligible_for_review' => false,
        ]);
        $this->postJson("$url/resume", $resume)->assertUnprocessable();
        $this->postJson("$url/suspend", ['reason' => ' '] + $suspend)->assertUnprocessable();
        $this->postJson("$url/suspend", $suspend)->assertNoContent();
        $this->postJson("$url/suspend", $suspend)->assertNoContent();
        $this->postJson("$url/resume", $resume)->assertUnprocessable();
        $resume = $this->statusPayload($project, 'Reviewed', true);
        $this->postJson("$url/resume", ['effective_on' => $this->yesterday] + $resume)->assertUnprocessable();
        $this->postJson("$url/resume", $resume)->assertNoContent();
        $this->postJson("$url/suspend", $suspend)->assertNoContent();
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
        self::assertSame($this->yesterday, $project->actual_start_date->toDateString());
        app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 60, 'Stocked');
        app(Stocking::class)->register($this->fo, $project, $otherUnit, $this->today, 40, 'Previously stocked', ProjectFundingSource::Association);
        $this->postJson("$url/suspend", $this->statusPayload($project))->assertNoContent();
        $this->postJson("$url/resume", $this->statusPayload($project, 'Reviewed again', true))->assertNoContent();
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        $this->getJson("$url/eligibility")->assertExactJson(['self_funded_share_percent' => '40.00', 'eligible_for_review' => false]);
        config(['project-workflow.graduation_thresholds.self_funded_share_percent' => 40]);
        $this->getJson("$url/eligibility")->assertExactJson(['self_funded_share_percent' => '40.00', 'eligible_for_review' => true]);
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        self::assertSame(2, ProjectAuditLog::where('project_id', $project->id)->where('action', 'project_suspend')->count());
    }

    public function test_status_http_completion_checks_blockers_and_exposes_only_immutable_admin_audit(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest();
        $base = "/projects/{$project->id}";
        $complete = "$base/status/complete";
        $form = $this->completionPayload($project);
        $this->actingAs($this->secretary)->postJson($complete, $form)->assertForbidden();
        $report = $this->postJson("$base/issues", $this->issuePayload())->assertCreated()->json('id');
        $this->actingAs($this->admin)->postJson($complete, $form)->assertUnprocessable();
        $gallery = "/admin$base/photos";
        $photoForm = ['photo' => UploadedFile::fake()->image('gallery.png'), 'caption' => 'Project gallery'];
        $this->post($gallery, $photoForm, ['Accept' => 'application/json'])->assertRedirect();
        $photo = ProjectPhoto::where('project_id', $project->id)->whereNull('issue_id')->sole();
        $this->patchJson("$gallery/{$photo->id}", ['published' => true])->assertRedirect();
        $this->patchJson("$gallery/{$photo->id}", ['published' => false])->assertRedirect();
        $final = app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Final, $this->today, 40);
        $sale = $this->actingAs($treasurer)->postJson($this->financeHarvestUrl($project, $harvest).'/sales', $this->salePayload('3'))->assertCreated()->json('id');
        $use = $this->postJson($this->financeHarvestUrl($project, $final).'/uses', $this->usePayload('1'))->assertCreated()->json('id');
        $expense = $this->postJson("$base/finance/expenses", $this->expensePayload('20') + ['cycle_id' => $cycle->id])->assertCreated()->json('id');
        $this->actingAs($this->admin)->postJson($complete, $form)->assertUnprocessable();
        $this->assertDatabaseHas('project_harvest_uses', ['id' => $use, 'status' => 'verified']);
        foreach (['sales' => $sale, 'expenses' => $expense] as $type => $id) {
            $this->actingAs($this->admin)->postJson($complete, $form)->assertUnprocessable();
            $this->actingAs($this->fo)->postJson("$base/finance/$type/$id/review", $this->reviewPayload($id))->assertNoContent();
        }
        $this->resolveCompletionIssue($base, $report);
        $this->postJson($complete, $form)->assertUnprocessable()->assertSee('Project conditions changed');
        $form = $this->completionPayload($project);
        $this->postJson($complete, ['bfar_confirmed' => false] + $form)->assertUnprocessable()->assertJsonValidationErrors('bfar_confirmed');
        $this->postJson($complete, ['reason' => ' '] + $form)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($complete, ['actual_end_on' => $this->future()] + $form)->assertUnprocessable();
        $this->postJson($complete, ['actual_end_on' => $this->yesterday] + $form)->assertUnprocessable();
        $this->postJson($complete, $form)->assertNoContent();
        $this->postJson($complete, $form)->assertNoContent();
        $this->postJson($complete, $this->completionPayload($project))->assertUnprocessable();
        self::assertSame(ProjectStatus::Completed, $project->refresh()->workflow_status);
        self::assertSame($this->admin->id, $project->closed_by);
        self::assertSame($this->today, $project->end_date->toDateString());
        $audit = "$base/status/audit";
        $rows = collect($this->getJson($audit)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data'));
        $entry = $rows->where('action', 'project_complete')->sole();
        self::assertSame($this->admin->id, $entry['actor_id']);
        self::assertSame(AccountRole::Admin->value, $entry['actor_role']);
        self::assertSame($form['reason'], $entry['reason']);
        self::assertSame('Ongoing', $entry['old_values']['status']);
        self::assertSame('Completed', $entry['new_values']['status']);
        self::assertTrue($entry['new_values']['bfar_confirmed']);
        $this->postJson($audit, [])->assertMethodNotAllowed();
        $this->deleteJson($audit.'/'.$entry['id'])->assertNotFound();
        $auditRow = DB::table('project_audit_logs')->where('id', $entry['id']);
        foreach ([fn () => $auditRow->update(['reason' => 'Changed']), fn () => $auditRow->delete()] as $attempt) {
            DB::beginTransaction();
            try {
                $attempt();
                self::fail('An immutable audit row accepted a change.');
            } catch (QueryException $failure) {
                self::assertSame('P0001', $failure->errorInfo[0]);
                self::assertStringContainsString('Project history is append-only', $failure->getMessage());
            } finally {
                DB::rollBack();
            }
        }
        $this->postJson("$base/status/suspend", $this->statusPayload($project))->assertUnprocessable();
        $this->post($gallery, $photoForm, ['Accept' => 'application/json'])->assertUnprocessable();
        $this->patchJson("$gallery/{$photo->id}", ['published' => true])->assertUnprocessable();
        $this->actingAs($this->fo)->getJson($audit)->assertForbidden();
        $this->postJson("$base/issues/$report/assessment", [
            'operation_key' => Str::uuid()->toString(), 'severity' => 'low', 'corrective_action' => 'Inspect', 'follow_up' => 'Follow up',
        ])->assertUnprocessable();
        $this->actingAs($this->secretary)->getJson($audit)->assertForbidden();
        $this->getJson("$base/issues/$report")->assertOk();
        $this->postJson("$base/issues", $this->issuePayload())->assertUnprocessable();
        $this->actingAs($this->otherSecretary)->getJson($audit)->assertNotFound();
    }

    public function test_status_http_completion_rolls_back_on_lock_and_audit_failures(): void
    {
        [$project, $cycle, $treasurer] = $this->financeHarvest(final: true);
        $url = "/projects/{$project->id}/status/complete";
        $form = $this->completionPayload($project);
        $config = config('database.connections.pgsql');
        self::assertSame(['pgsql', '127.0.0.1', '55433', 'assocmap_phase1_test', 'disable'], array_map(fn ($key) => $config[$key], ['driver', 'host', 'port', 'database', 'sslmode']));
        self::assertEmpty($config['url'] ?? null);
        config(['database.connections.completion_blocker' => $config]);
        $blocker = DB::connection('completion_blocker');
        $this->actingAs($this->admin);
        try {
            $target = $blocker->selectOne('select current_database() as db, host(inet_server_addr()) as host, inet_server_port() as port, pg_backend_pid() as pid');
            self::assertSame(['assocmap_phase1_test', '127.0.0.1', 55433], [$target->db, $target->host, $target->port]);
            self::assertNotSame(DB::selectOne('select pg_backend_pid() as pid')->pid, $target->pid);
            $blocker->beginTransaction();
            $blocker->statement("SET LOCAL lock_timeout = '400ms'");
            $blocker->statement('LOCK TABLE assocmap.project_expenses IN ACCESS EXCLUSIVE MODE');
            DB::statement("SET LOCAL lock_timeout = '400ms'");
            Log::spy();
            $this->postJson($url, $form)->assertInternalServerError();
            Log::shouldHaveReceived('error')->with('Association database request failed.', Mockery::on(
                fn (array $details) => $details['sqlstate'] === '55P03' && $details['route'] === 'projects.status.complete',
            ))->once();
        } finally {
            $blocker->rollBack();
            DB::purge('completion_blocker');
            DB::statement('SET LOCAL lock_timeout = DEFAULT');
        }
        $finance = "/projects/{$project->id}/finance/expenses";
        $expense = $this->actingAs($treasurer)->postJson($finance, $this->expensePayload('50') + ['cycle_id' => $cycle->id])
            ->assertCreated()->json('id');
        $this->actingAs($this->admin)->postJson($url, $form)->assertUnprocessable();
        $this->actingAs($this->fo)->postJson("$finance/$expense/review", $this->reviewPayload($expense))->assertNoContent();
        $this->actingAs($this->admin);
        $fail = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $entry) use ($project, &$fail): void {
            if ($fail && $entry->project_id === $project->id && $entry->action === 'project_complete') {
                $entry->actor_id = null;
            }
        });
        $this->postJson($url, $form)->assertInternalServerError();
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        self::assertNull($project->closed_at);
        self::assertSame(0, ProjectAuditLog::where('project_id', $project->id)->where('action', 'project_complete')->count());
        $fail = false;
        $this->postJson($url, $form)->assertNoContent();
    }

    public function test_issue_http_loss_route_and_retired_writers(): void
    {
        [$project, $input, $unit, $treasurer] = $this->production();
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 10, 'Stocked');
        $root = "/projects/{$project->id}";
        $loss = "$root/production/cycles/{$cycle->id}/production-loss";
        $report = ['operation_key' => Str::uuid()->toString(), 'title' => 'Loss', 'description' => 'Storm loss', 'incident_on' => $this->today];
        $id = $this->actingAs($this->secretary)->postJson($loss, $report)->assertCreated()->json('id');
        $this->postJson($loss, $report)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson($loss, ['operation_key' => Str::uuid()->toString()] + $report)->assertUnprocessable();
        $this->getJson("$root/issues/flags")->assertOk()->assertJsonPath('loss_issue_ids', [$id]);
        $this->confirmRemaining($cycle, $id);
        $this->getJson("$root/issues/flags")->assertOk()->assertJsonPath('loss_issue_ids', []);
        $this->postJson($loss, $report)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson("/member$root/issues", [])->assertGone();
        $this->postJson("/member$root/official-issues", [])->assertGone();
        $this->patchJson("/member$root/issue-reports/$id", [])->assertGone();
        $this->actingAs($this->fo)->postJson("/field-officer$root/issues/$id/investigate", [])->assertGone();
        $this->postJson("/field-officer$root/issues/$id/resolve", [])->assertGone();
        $this->actingAs($this->admin)->postJson("/admin$root/close", [])->assertGone();
        $this->patchJson("$root/dates", [])->assertGone();
        self::assertSame(1, $project->issues()->count());
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
    }

    private function issuePayload(): array
    {
        return ['operation_key' => Str::uuid()->toString(), 'category' => 'other', 'title' => 'Project concern',
            'incident_on' => $this->today, 'description' => 'Synthetic observations'];
    }

    private function issuePhoto(string $suffix = ''): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aMt0AAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent('evidence.png', $png.$suffix);
    }

    private function statusPayload(Project $project, string $reason = 'Review required', bool $reviewed = false): array
    {
        return ['operation_key' => Str::uuid()->toString(), 'effective_on' => $this->today, 'reason' => $reason,
            'status_version' => app(ProjectStatusTransitions::class)->version($project->fresh())]
            + ($reviewed ? ['conditions_reviewed' => true] : []);
    }

    private function resolveCompletionIssue(string $base, string $id): void
    {
        $this->actingAs($this->fo)->postJson("$base/issues/$id/assessment", [
            'operation_key' => (string) Str::uuid(), 'severity' => 'low', 'corrective_action' => 'Inspect', 'follow_up' => 'Verify',
        ])->assertNoContent();
        $this->postJson("$base/issues/$id/resolution", [
            'operation_key' => (string) Str::uuid(), 'resolved_on' => $this->today, 'resolution' => 'Inspected and cleared',
        ])->assertNoContent();
        $this->actingAs($this->admin);
    }

    private function completionPayload(Project $project): array
    {
        return ['status_version' => app(ProjectStatusTransitions::class)->version($project->fresh()),
            'operation_key' => Str::uuid()->toString(), 'actual_end_on' => $this->today, 'reason' => 'BFAR confirmed graduation', 'bfar_confirmed' => true];
    }
}
