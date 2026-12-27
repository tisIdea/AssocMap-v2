<?php

namespace Tests\ProjectPhase2A;

use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInputCategory;
use App\Models\ProjectIssueSeverity;
use App\Models\ProjectStatus;
use App\Models\ProjectStatusRequest;
use App\Services\Project\InputReceipts;
use App\Services\Project\Issues;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Sites;
use App\Services\Project\Stocking;
use App\Services\Project\Units;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ProjectStatusRequestScenarios
{
    private function submission(Project $project, ?ProjectStatusRequest $pending = null): array
    {
        $data = $this->statusPayload($project, 'Storm conditions');
        unset($data['effective_on']);

        return $data + ($pending ? ['kind' => $pending->kind, 'request_id' => $pending->id] : []);
    }

    public function test_status_request_assignment_withdrawal_and_stale_decisions(): void
    {
        $this->withoutVite();
        $project = $this->approve();
        $url = "/projects/{$project->id}/status";
        $request = $this->submission($project);
        $this->actingAs($this->otherSecretary)->postJson("$url/endorse", $request)->assertNotFound();
        $this->actingAs($this->formerFo)->postJson("$url/endorse", $request)->assertNotFound();
        $this->actingAs($this->admin)->postJson("$url/endorse", $request)->assertForbidden();
        $this->actingAs($this->secretary)->postJson("$url/endorse", $request)->assertForbidden();
        $this->actingAs($this->fo)->postJson("$url/endorse", ['reason' => ' '] + $request)->assertUnprocessable();
        $this->postJson("$url/request-resume", $request)->assertUnprocessable();
        $this->postJson("$url/endorse", $request)->assertNoContent();
        $this->postJson("$url/endorse", $request)->assertNoContent();
        $this->postJson("$url/endorse", ['reason' => 'Changed'] + $request)->assertUnprocessable();
        $this->postJson("$url/endorse", $this->submission($project))->assertUnprocessable();
        $pending = $project->statusRequests()->sole();
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
        $action = $this->submission($project, $pending);
        $this->postJson("$url/approve", $action + ['effective_on' => $this->today])->assertForbidden();
        $this->postJson("$url/decline", $action)->assertForbidden();
        $this->actingAs($this->secretary)->get(route('member.projects.show', $project))->assertOk()->assertDontSee('Storm conditions');
        DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on')
            ->update(['field_officer_id' => $this->formerFo->id]);
        $this->actingAs($this->fo)->postJson("$url/withdraw", $action)->assertNotFound();
        $this->actingAs($this->formerFo)->get(route('field-officer.projects.show', $project))->assertOk()
            ->assertSee('Pending suspension endorsement')->assertSee('Withdraw request')->assertDontSee('Approve suspension');
        $this->postJson("$url/withdraw", ['reason' => ' '] + $action)->assertUnprocessable();
        $this->postJson("$url/withdraw", $action)->assertNoContent();
        $this->postJson("$url/withdraw", $action)->assertNoContent();
        self::assertSame('withdrawn', $pending->refresh()->status);
        self::assertSame($this->fo->id, $pending->requested_by);
        self::assertSame($this->formerFo->id, $pending->decided_by);
        self::assertNotNull($pending->decided_at);
        $this->postJson("$url/endorse", $this->submission($project))->assertNoContent();
        $this->actingAs($this->admin)->postJson("$url/approve", $action + ['effective_on' => $this->today])->assertUnprocessable();
        $this->postJson("$url/decline", $this->submission($project, $pending))->assertUnprocessable();
        $second = $project->statusRequests()->where('status', 'pending')->sole();
        $this->postJson("$url/decline", ['reason' => ' '] + $this->submission($project, $second))->assertUnprocessable();
        $this->postJson("$url/decline", $this->submission($project, $second))->assertNoContent();
        self::assertSame('declined', $second->refresh()->status);
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
    }

    public function test_status_request_critical_review_rechecks_both_resumption_paths_and_audit(): void
    {
        [$project] = $this->financeHarvest(final: true);
        $url = "/projects/{$project->id}/status";
        $this->actingAs($this->fo)->postJson("$url/endorse", $this->submission($project))->assertNoContent();
        $endorsement = $project->statusRequests()->sole();
        $approve = $this->submission($project, $endorsement) + ['effective_on' => $this->today];
        $this->actingAs($this->admin)->postJson("$url/approve", $approve)->assertNoContent();
        $this->postJson("$url/approve", $approve)->assertNoContent();
        self::assertSame('approved', $endorsement->refresh()->status);
        self::assertSame(ProjectStatus::Suspended, $project->refresh()->workflow_status);
        $this->actingAs($this->fo)->postJson("$url/request-resume", $this->submission($project))->assertNoContent();
        $pending = $project->statusRequests()->where('status', 'pending')->sole();
        $resume = fn () => $this->submission($project, $pending) + ['effective_on' => $this->today, 'conditions_reviewed' => true];
        $stale = $resume();
        $issues = app(Issues::class);
        $problem = $issues->report($this->secretary, $project, 'site', 'Storm', $this->today, 'Flood');
        $issues->assess($this->fo, $project, $problem, ProjectIssueSeverity::Critical, 'Inspect', 'Check');
        $this->actingAs($this->admin)->postJson("$url/approve", $stale)->assertUnprocessable();
        $this->postJson("$url/approve", $resume())->assertUnprocessable();
        $this->postJson("$url/resume", $this->statusPayload($project, 'Review', true))->assertUnprocessable();
        $this->denies(fn () => app(ProjectStatusTransitions::class)->resume($this->admin, $project, 'Review', $this->today, reviewed: true), 'Critical');
        self::assertSame('pending', $pending->refresh()->status);
        $issues->resolve($this->fo, $project, $problem, $this->today, 'Safe');
        self::assertSame(ProjectStatus::Suspended, $project->refresh()->workflow_status);
        $this->postJson("$url/approve", $stale)->assertUnprocessable();
        $this->postJson("$url/approve", ['conditions_reviewed' => false] + $resume())->assertUnprocessable();
        $this->postJson("$url/resume", $this->statusPayload($project))->assertUnprocessable();
        $this->postJson("$url/approve", $resume())->assertNoContent();
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        $audit = ProjectAuditLog::where('project_id', $project->id)->where('action', 'project_resume')->sole();
        self::assertTrue($audit->new_values['conditions_reviewed']);
        self::assertSame($pending->id, $audit->new_values['request_id']);
        self::assertSame('approved', $pending->refresh()->status);
        $this->postJson("$url/approve", $resume())->assertUnprocessable();
    }

    public function test_status_request_direct_actions_close_matching_requests_once_and_block_completion(): void
    {
        [$project] = $this->financeHarvest(final: true);
        $url = "/projects/{$project->id}/status";
        $stale = $this->statusPayload($project);
        $this->actingAs($this->fo)->postJson("$url/endorse", $this->submission($project))->assertNoContent();
        $pending = $project->statusRequests()->sole();
        $this->actingAs($this->admin)->postJson("$url/complete", $this->completionPayload($project))->assertUnprocessable();
        self::assertStringContainsString('suspension endorsement', implode(' ', app(ProjectStatusTransitions::class)->completionBlockers($project->refresh())));
        $this->postJson("$url/suspend", $stale)->assertUnprocessable();
        $direct = $this->statusPayload($project);
        $this->postJson("$url/suspend", $direct)->assertNoContent();
        $this->postJson("$url/suspend", $direct)->assertNoContent();
        self::assertSame('direct', $pending->refresh()->status);
        self::assertSame($this->admin->id, $pending->decided_by);
        self::assertSame(1, ProjectAuditLog::where('project_id', $project->id)->where('action', 'project_suspend')->count());
        $this->postJson("$url/decline", $this->submission($project, $pending))->assertUnprocessable();
        $this->actingAs($this->fo)->postJson("$url/request-resume", $this->submission($project))->assertNoContent();
        $this->actingAs($this->admin)->postJson("$url/resume", $this->statusPayload($project, 'Safe', true))->assertNoContent();
        self::assertSame(2, $project->statusRequests()->where('status', 'direct')->count());
        $this->postJson("$url/suspend", $stale)->assertUnprocessable();
        $this->postJson("$url/complete", $this->completionPayload($project))->assertNoContent();
        $this->postJson("$url/suspend", $this->statusPayload($project))->assertUnprocessable();
        $this->postJson("$url/resume", $this->statusPayload($project, 'Safe', true))->assertUnprocessable();
        $this->actingAs($this->fo)->postJson("$url/endorse", $this->submission($project))->assertUnprocessable();
        self::assertSame(ProjectStatus::Completed, $project->refresh()->workflow_status);
    }

    public function test_status_request_independent_pending_conflict_and_transition_rollback(): void
    {
        $project = $this->approve();
        $url = "/projects/{$project->id}/status";
        $this->actingAs($this->fo)->postJson("$url/endorse", $this->submission($project))->assertNoContent();
        $pending = $project->statusRequests()->sole();
        $competitor = $this->financeBlocker();
        try {
            $competitor->beginTransaction();
            $competitor->statement("SET LOCAL lock_timeout = '400ms'");
            $competitor->table('project_status_requests')->insert([
                'id' => (string) Str::uuid(), 'project_id' => $project->id, 'requested_by' => $this->fo->id,
                'kind' => 'resume', 'reason' => 'Competing request',
            ]);
            self::fail('Only one pending request can reserve the project.');
        } catch (QueryException $exception) {
            self::assertSame('55P03', $exception->errorInfo[0]);
            self::assertStringContainsString('project_status_requests_one_pending', $exception->errorInfo[2]);
        } finally {
            $competitor->rollBack();
            DB::purge('finance_blocker');
        }
        $fail = true;
        ProjectAuditLog::creating(function ($log) use (&$fail, $project) {
            if ($fail && $log->project_id === $project->id && $log->action === 'project_suspend') {
                $log->actor_id = null;
            }
        });
        $approval = $this->submission($project, $pending) + ['effective_on' => $this->today];
        $this->actingAs($this->admin)->postJson("$url/approve", $approval)->assertInternalServerError();
        self::assertSame('pending', $pending->refresh()->status);
        self::assertNull($pending->decided_by);
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
        $fail = false;
        $this->postJson("$url/approve", $approval)->assertNoContent();
        self::assertSame(ProjectStatus::Suspended, $project->refresh()->workflow_status);
    }

    public function test_status_request_preserves_receipt_corrections_and_limits_review_to_prior_excess(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $receipts = app(InputReceipts::class);
        $original = $receipts->record($this->secretary, $project, $input, $this->today, 100, 'pieces', 'Receiver');
        $prior = $receipts->record($this->secretary, $project, $input, $this->today, 5000, 'pieces', 'Receiver');
        $status = app(ProjectStatusTransitions::class);
        $status->suspend($this->admin, $project, 'Storm', $this->today);
        $url = $this->receiptUrl($project, $input);
        $this->actingAs($this->fo)->postJson("$url/$prior->id/actions/verify", $this->inventoryChange())->assertCreated();
        $new = $receipts->correct($this->admin, $project, $input, $original, $this->today, 200, 'pieces', 'Receiver', 'Corrected count');
        $this->getJson("$url?workspace=1")->assertOk()->assertJsonFragment(['review_deferred' => true]);
        $this->postJson("$url/$new->id/actions/verify", $this->inventoryChange())->assertUnprocessable();
        $status->resume($this->admin, $project, 'Reviewed current conditions', $this->today, reviewed: true);
        $this->postJson("$url/$new->id/actions/verify", $this->inventoryChange())->assertCreated();
    }

    public function test_status_request_suspended_operations_keep_existing_permissions(): void
    {
        [$project, $input, $unit, $treasurer, $second, $site] = $this->production();
        $url = "/projects/{$project->id}/status";
        $this->actingAs($this->admin)->postJson("$url/suspend", $this->statusPayload($project))->assertNoContent();
        $receipts = app(InputReceipts::class);
        $this->denies(fn () => $receipts->record($this->secretary, $project, $input, $this->today, 100, 'pieces', 'Receiver'), 'project status');
        $this->denies(fn () => $receipts->recordAdditional($this->secretary, $project, 'Feed', ProjectInputCategory::Feed, 'bags', $this->today, 50, 'Receiver'), 'project status');
        $this->denies(fn () => app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 20, 'Stock'), 'project status');
        $this->denies(fn () => app(Stocking::class)->register($this->fo, $project, $second, $this->today, 20, 'Existing', ProjectFundingSource::Saad), 'project status');
        $this->denies(fn () => app(Sites::class)->recordInstallation($this->secretary, $project, $site, $this->today, false), 'project status');
        app(Units::class)->inspect($this->fo, $project, $site, $unit, $this->today, 'Inspected');
        self::assertSame(ProjectStatus::Suspended, $project->refresh()->workflow_status);
        $this->postJson("$url/resume", $this->statusPayload($project, 'Reviewed', true))->assertNoContent();
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
    }
}
