<?php

namespace Tests\ProjectPhase2A;

use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectInputCategory;
use App\Models\ProjectIssue;
use App\Models\ProjectPhoto;
use App\Models\ProjectStatus;
use App\Services\Project\InputReceipts;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Sites;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait ProjectCompletionScenarios
{
    private function checkClosure(Project $project, string ...$expected): void
    {
        $blockers = app(ProjectStatusTransitions::class)->completionBlockers($project->fresh());
        self::assertCount(count($expected), $blockers, implode(' ', $blockers));
        $response = $this->actingAs($this->admin)->postJson("/projects/{$project->id}/status/complete", $this->completionPayload($project))
            ->assertUnprocessable();
        foreach ($expected as $message) {
            self::assertStringContainsString($message, implode(' ', $blockers));
            $response->assertSee($message);
        }
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
    }

    private function scheduleForCompletion(Project $project): string
    {
        config(['project-workflow.training_writes_enabled' => true]);

        return $this->actingAs($this->fo)->postJson(route('projects.training-sessions.store', $project),
            ['scheduled_on' => now('Asia/Manila')->addDays(10)->toDateString()] + $this->trainingPayload())->assertCreated()->json('id');
    }

    public function test_completion_single_excess_purchase_and_endorsement_blockers(): void
    {
        [$project] = $this->financeHarvest(final: true);
        $status = "/projects/{$project->id}/status";
        $this->actingAs($this->fo)->postJson("$status/endorse", $this->submission($project))->assertNoContent();
        $this->checkClosure($project, 'suspension endorsement');
        $request = $project->statusRequests()->sole();
        $this->actingAs($this->fo)->postJson("$status/withdraw", $this->submission($project, $request))->assertNoContent();
        $input = $this->input($project);
        $receipts = app(InputReceipts::class);
        $receipt = $receipts->record($this->secretary, $project, $input, $this->today, 5100, 'pieces', 'Receiver');
        $this->checkClosure($project, 'delivery excess');
        $this->actingAs($this->fo)->postJson($this->receiptUrl($project, $input)."/{$receipt->id}/actions/verify", $this->inventoryChange())->assertCreated();
        $receipts->recordAdditional($this->secretary, $project, 'Feed purchase', ProjectInputCategory::Feed, 'kg', $this->today, 30, 'Receiver');
        $this->checkClosure($project, 'verified expense');
    }

    public function test_completion_all_ten_blockers_are_reported_and_rechecked(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest();
        $base = "/projects/{$project->id}";
        $this->checkClosure($project, 'Growing cycles');
        $site = $project->sites()->sole();
        $issue = $this->actingAs($this->secretary)->postJson("$base/issues", ['category' => 'site', 'site_id' => $site->id] + $this->issuePayload())
            ->assertCreated()->json('id');
        app(Sites::class)->flagDamage($this->fo, $project, $site, ProjectIssue::findOrFail($issue), $this->today, 'Damage observed');
        $input = $this->input($project);
        $receipts = app(InputReceipts::class);
        $receipts->record($this->secretary, $project, $input, $this->today, 5100, 'pieces', 'Receiver');
        $receipts->recordAdditional($this->secretary, $project, 'Feed purchase', ProjectInputCategory::Feed, 'kg', $this->today, 30, 'Receiver');
        $this->actingAs($treasurer)->postJson($this->financeHarvestUrl($project, $harvest).'/sales', $this->salePayload('1'))->assertCreated();
        $loss = $this->harvestCycleUrl($project, $cycle).'/production-loss';
        $id = $this->actingAs($this->secretary)->postJson($loss, ['operation_key' => (string) Str::uuid(),
            'incident_on' => $this->today, 'title' => 'Storm', 'description' => 'Remaining stock lost'])->assertCreated()->json('id');
        $this->actingAs($this->fo)->postJson("$loss/actions/return", $this->lossDecision($cycle, $id))->assertNoContent();
        $this->scheduleForCompletion($project);
        $this->postJson("$base/status/endorse", $this->submission($project))->assertNoContent();
        $messages = ['Growing cycles', 'financial entries', 'verified expense', 'open issues', 'site damage',
            'production losses', 'delivery excess', 'Resolve returned entries', 'future scheduled training', 'suspension endorsement'];
        $this->checkClosure($project, ...$messages);
        $this->get(route('admin.projects.show', $project))->assertOk()->assertSeeInOrder($messages)
            ->assertSee('data-continuation-open="complete" disabled', false);
    }

    public function test_completion_returned_sale_remains_blocked_after_resubmission_and_history_survives_reopening(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest(final: true);
        $base = "/projects/{$project->id}";
        $id = $this->actingAs($treasurer)->postJson($this->financeHarvestUrl($project, $harvest).'/sales', $this->salePayload('2'))->assertCreated()->json('id');
        $path = "$base/finance/sales/$id";
        $this->checkClosure($project, 'financial entries');
        $this->actingAs($this->fo)->postJson("$path/review", $this->financeOperation([
            'decision' => 'return', 'entry_version' => $id, 'reason' => 'Check price',
        ]))->assertNoContent();
        $this->checkClosure($project, 'financial entries', 'Resolve returned entries');
        $sale = ProjectHarvestSale::findOrFail($id);
        $this->actingAs($treasurer)->postJson("$path/resubmissions", $this->financeOperation([
            'entry_version' => $sale->entry_version, 'unit_price' => '150', 'reason' => 'Corrected price',
        ]))->assertNoContent();
        $this->checkClosure($project, 'financial entries', 'Resolve returned entries');
        $this->actingAs($this->fo)->postJson("$path/review", $this->financeOperation([
            'decision' => 'verify', 'entry_version' => $sale->refresh()->entry_version,
        ]))->assertNoContent();
        $before = $sale->refresh()->getAttributes();
        $complete = "$base/status/complete";
        $reopen = "$base/status/reopen";
        $first = $this->completionPayload($project);
        $this->postJson($complete, $first)->assertForbidden();
        $this->actingAs($this->admin)->postJson($complete, $first)->assertNoContent();
        $event = ProjectAuditLog::where('project_id', $project->id)->where('action', 'project_complete')->sole();
        $this->actingAs($treasurer)->get(route('member.workspace.timeline', ['project' => $project->id]))->assertOk()->assertSee('Harvest recorded');
        $form = ['purpose' => 'Necessary record corrections', 'reason' => 'Correct site inspection record'] + $this->submission($project);
        $this->postJson($reopen, $form)->assertForbidden();
        $this->actingAs($this->fo)->postJson($reopen, $form)->assertForbidden();
        $this->actingAs($this->admin)->postJson($reopen, ['reason' => ' '] + $form)->assertUnprocessable();
        $this->postJson($reopen, ['purpose' => 'New business'] + $form)->assertUnprocessable();
        $this->postJson($reopen, $form)->assertNoContent();
        $this->postJson($reopen, $form)->assertNoContent();
        $stale = ['operation_key' => (string) Str::uuid()] + $form;
        $this->postJson($reopen, $stale)->assertUnprocessable();
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        self::assertNull($project->closed_by);
        self::assertNull($project->closed_at);
        self::assertNull($project->end_date);
        $this->postJson($complete, ['operation_key' => (string) Str::uuid()] + $first)->assertUnprocessable()->assertSee('Project conditions changed');
        $this->postJson($complete, ['bfar_confirmed' => false] + $this->completionPayload($project))->assertUnprocessable();
        $this->postJson($complete, ['actual_end_on' => null] + $this->completionPayload($project))->assertUnprocessable();
        $training = $this->scheduleForCompletion($project);
        $this->checkClosure($project, 'future scheduled training');
        $this->actingAs($this->fo)->postJson(route('projects.training-sessions.cancel', [$project, $training]),
            ['operation_key' => (string) Str::uuid(), 'cancellation_reason' => 'Venue closed'])->assertOk()->assertJsonPath('id', $training);
        $this->actingAs($this->admin)->postJson($complete, $this->completionPayload($project))->assertNoContent();
        $this->postJson($reopen, $stale)->assertUnprocessable();
        self::assertSame($before, $sale->fresh()->getAttributes());
        self::assertSame($event->getAttributes(), $event->fresh()->getAttributes());
        $events = ProjectAuditLog::where('project_id', $project->id);
        self::assertSame(2, (clone $events)->where('action', 'project_complete')->where('new_values->bfar_confirmed', true)->count());
        $history = $events->where('action', 'project_reopen')->sole();
        self::assertSame($this->today, $history->old_values['end_date']);
        self::assertSame($this->admin->id, $history->old_values['closed_by']);
        self::assertSame($form['reason'], $history->reason);
        self::assertSame(ProjectStatus::Completed, $project->refresh()->workflow_status);
    }

    public function test_completion_cannot_skip_a_contended_training_check(): void
    {
        [$project] = $this->financeHarvest(final: true);
        $other = $this->financeBlocker();
        $transitions = app(ProjectStatusTransitions::class);
        try {
            $other->beginTransaction();
            $other->statement("SET LOCAL lock_timeout = '400ms'");
            $other->statement('LOCK TABLE assocmap.project_trainings IN ACCESS EXCLUSIVE MODE');
            DB::statement("SET LOCAL lock_timeout = '400ms'");
            try {
                $transitions->complete($this->admin, $project, 'Graduation', $this->today, true);
                self::fail('Completion bypassed a locked training check.');
            } catch (QueryException $failure) {
                self::assertSame('55P03', $failure->errorInfo[0]);
                self::assertStringContainsString('project_trainings', $failure->getSql());
            }
        } finally {
            $other->rollBack();
            DB::purge('finance_blocker');
            DB::statement('SET LOCAL lock_timeout = DEFAULT');
        }
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        self::assertFalse($project->auditLogs()->where('action', 'project_complete')->exists());
        $transitions->complete($this->admin, $project, 'Graduation', $this->today, true);
        self::assertSame(ProjectStatus::Completed, $project->refresh()->workflow_status);
    }

    public function test_completion_reopening_requires_its_audit_and_can_correct_an_erroneous_end_date(): void
    {
        $project = $this->approve();
        $project->forceFill(['workflow_status' => ProjectStatus::Ongoing, 'actual_start_date' => $this->yesterday])->save();
        $base = "/projects/{$project->id}/status";
        $this->actingAs($this->admin)->postJson("$base/complete", $this->completionPayload($project))->assertNoContent();
        $reject = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $event) use (&$reject, $project) {
            if ($reject && $event->project_id === $project->id && $event->action === 'project_reopen') {
                return false;
            }
        });
        $form = ['purpose' => 'Erroneous completion', 'reason' => 'Correct actual end date'] + $this->submission($project);
        $this->postJson("$base/reopen", $form)->assertUnprocessable();
        self::assertSame(ProjectStatus::Completed, $project->refresh()->workflow_status);
        self::assertSame($this->today, $project->end_date->toDateString());
        self::assertSame($this->admin->id, $project->closed_by);
        $reject = false;
        $this->postJson("$base/reopen", $form)->assertNoContent();
        $this->postJson("$base/reopen", $this->submission($project) + ['purpose' => 'Erroneous completion'])->assertUnprocessable();
        $this->postJson("$base/complete", ['actual_end_on' => $this->yesterday] + $this->completionPayload($project))->assertNoContent();
        self::assertSame($this->yesterday, $project->refresh()->end_date->toDateString());
        self::assertSame(1, $project->auditLogs()->where('action', 'project_reopen')->count());
        self::assertSame(2, $project->auditLogs()->where('action', 'project_complete')->count());
    }

    public function test_completion_publication_retention_and_documented_unpublication(): void
    {
        [$project] = $this->financeHarvest(final: true);
        $site = $project->sites()->sole();
        $sites = app(Sites::class);
        $sites->publish($this->fo, $project, $site, $this->today);
        $hidden = $sites->placePin($this->fo, $project, $this->barangay, 'Hidden pin', 123.94, 10.29);
        $disk = Storage::fake('local');
        $photo = ProjectPhoto::query()->forceCreate(['project_id' => $project->id, 'uploaded_by' => $this->admin->id,
            'path' => 'project-photos/synthetic.png', 'caption' => 'Published before closure']);
        $disk->put($photo->path, UploadedFile::fake()->image('gallery.png')->get());
        $private = ProjectPhoto::query()->forceCreate(['project_id' => $project->id, 'uploaded_by' => $this->admin->id,
            'path' => 'project-photos/private.png', 'caption' => 'Private still']);
        $visibility = route('projects.photos.visibility', [$project, $photo]);
        $publication = $this->siteUrl($project, $site->id).'/publication';
        $this->actingAs($this->admin)->patchJson($visibility, ['published' => true])->assertOk();
        $this->postJson("/projects/{$project->id}/status/complete", $this->completionPayload($project))->assertNoContent();
        $feed = route('public.project-sites', ['association' => $project->association_id]);
        $detail = route('public.map.association', $this->association);
        $image = route('public.map.photo', $photo);
        $this->getJson($feed)->assertOk()->assertJsonCount(1, 'features')->assertJsonPath('features.0.properties.status', 'Completed');
        $this->get($detail)->assertOk()->assertSee('Completed')->assertSee($photo->caption)->assertDontSee($private->caption);
        $this->get($image)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('public.map.photo', $private))->assertNotFound();
        self::assertNull($hidden->fresh()->published_at);
        $this->get(route('gis.locations.show', $site))->assertOk()->assertSee('Privacy or safety reason')->assertSee('Unpublish photo')->assertDontSee('Upload Photos');
        $this->patchJson($visibility, ['published' => false])->assertUnprocessable();
        $this->patchJson($publication, ['published' => false, 'reason' => '  '])->assertUnprocessable();
        $withdraw = ['published' => false, 'reason' => 'Privacy of residents'];
        $this->actingAs($this->formerFo)->patchJson($visibility, $withdraw)->assertNotFound();
        $this->patchJson($publication, $withdraw)->assertNotFound();
        $this->actingAs($this->fo)->patchJson($visibility, $withdraw)->assertOk();
        $this->get($image)->assertNotFound();
        $this->get($detail)->assertOk()->assertDontSee($photo->caption);
        $this->patchJson($visibility, ['published' => true, 'reason' => 'Republish'])->assertUnprocessable();
        $this->actingAs($this->admin)->patchJson($publication, $withdraw)->assertNoContent();
        $this->getJson($feed)->assertOk()->assertJsonCount(0, 'features');
        $this->get($detail)->assertNotFound();
        $this->get(route('projects.photos.preview', [$project, $photo]))->assertOk();
        $this->assertDatabaseHas('project_audit_logs', ['action' => 'site_withdrawn', 'record_id' => $site->id, 'reason' => $withdraw['reason']]);
        $this->assertDatabaseHas('project_audit_logs', ['action' => 'gallery_visibility', 'record_id' => $photo->id, 'reason' => $withdraw['reason']]);
        self::assertSame(ProjectStatus::Completed, $project->refresh()->workflow_status);
        $disk->assertExists($photo->path);
    }
}
