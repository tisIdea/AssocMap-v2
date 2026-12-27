<?php

namespace Tests\ProjectPhase2A;

use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectIssue;
use App\Models\ProjectIssueSeverity;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectStatus;
use App\Models\ProjectStocking;
use App\Models\User;
use App\Services\FieldOfficerDashboard;
use App\Services\Project\Harvests;
use App\Services\Project\Issues;
use App\Services\Project\ProductionLosses;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Stocking;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ProductionLossScenarios
{
    private function lossDecision(ProjectProductionCycle $cycle, ?string $id, ?string $kg = null): array
    {
        $cycle->refresh();

        return array_filter([
            'issue_id' => $id, 'operation_key' => (string) Str::uuid(), 'version' => $cycle->loss_version ?? $cycle->id,
            'reason' => 'Inspected remaining stock', 'reviewed_kg' => $kg,
        ], fn ($v) => $v !== null);
    }

    private function confirmRemaining(ProjectProductionCycle $cycle, string $id): void
    {
        $losses = app(ProductionLosses::class);
        $losses->decide($this->fo, $cycle->project, $cycle, 'confirm', $this->lossDecision($cycle, $id, (string) $losses->yieldKg($cycle)));
    }

    private function lossFixture(): array
    {
        [$project, $input, $unit, $treasurer] = $this->production();
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 50, 'Stock');
        $url = $this->harvestCycleUrl($project, $cycle).'/production-loss';
        $data = ['incident_on' => $this->today, 'title' => 'Storm', 'description' => 'All remaining stock lost'];

        return [$project, $cycle, $treasurer, $url, $data];
    }

    public function test_loss_legacy_closed_history_is_visible_without_reopening_officer_work(): void
    {
        $this->withoutVite();
        [$project, $cycle, $treasurer, $url, $data] = $this->lossFixture();
        $id = $this->actingAs($treasurer)->postJson($url, $data)->assertCreated()->json('id');
        $this->actingAs($this->fo);
        $listed = fn () => Project::query()->whereKey($project->id)->withOpenIssues()->exists();
        $queued = fn () => app(FieldOfficerDashboard::class)->forOfficer($this->fo, true)['attention']->contains('detail', 'Storm');
        self::assertTrue($listed());
        self::assertTrue($queued());
        $detail = route('field-officer.projects.show', ['project' => $project, 'tab' => 'issues', 'issue' => $id]);
        $this->get($detail)->assertOk()->assertSee('Pending · View cycle')->assertDontSee('data-continuation-open="assess"', false);
        // An older loss can have a closed cycle and an issue whose original status was open.
        ProjectIssue::findOrFail($id)->forceFill(['loss_state' => 'legacy_closed'])->save();
        $cycle->forceFill(['status' => ProductionCycleStatus::Lost, 'loss_issue_id' => $id])->save();
        self::assertFalse($listed());
        self::assertFalse($queued());
        self::assertFalse(app(Issues::class)->flags($treasurer, $project)['unresolved']);
        $this->get($detail)->assertOk()->assertSee('Legacy Closed · View cycle');
        $this->postJson("$url/actions/confirm", $this->lossDecision($cycle, $id, '0'))->assertUnprocessable();
    }

    public function test_loss_unresolved_index_blocks_a_competing_report_until_resolution(): void
    {
        [$project, $cycle, , $url, $data] = $this->lossFixture();
        $id = $this->actingAs($this->secretary)->postJson($url, $data)->assertCreated()->json('id');
        $this->actingAs($this->fo)->postJson("$url/actions/return", $this->lossDecision($cycle, $id))->assertNoContent();
        $competitor = $this->financeBlocker();
        try {
            $competitor->beginTransaction();
            $competitor->statement("SET LOCAL lock_timeout = '400ms'");
            $competitor->table('project_issues')->insert($data + [
                'id' => (string) Str::uuid(), 'project_id' => $project->id, 'cycle_id' => $cycle->id,
                'category' => 'production_loss', 'recorded_by' => $this->secretary->id, 'status' => 'open', 'loss_state' => 'pending',
            ]);
            self::fail('The unresolved report must reserve its cycle.');
        } catch (QueryException $exception) {
            self::assertSame('55P03', $exception->errorInfo[0]);
            self::assertStringContainsString('project_issues_one_unresolved_loss', $exception->errorInfo[2]);
        } finally {
            $competitor->rollBack();
            DB::purge('finance_blocker');
        }
        self::assertSame('returned', $cycle->issues()->sole()->loss_state);
    }

    public function test_loss_member_withdraw_dismiss_repeat_and_expired_authority(): void
    {
        [$project, $cycle, $treasurer, $url, $data] = $this->lossFixture();
        $member = User::factory()->create();
        DB::table('memberships')->insert([
            'id' => (string) Str::uuid7(), 'association_id' => $project->association_id, 'user_id' => $member->id,
            'first_name' => 'Synthetic', 'last_name' => 'Member', 'joined_on' => $this->yesterday,
        ]);
        $this->actingAs($this->admin)->postJson($url, $data)->assertForbidden();
        $this->actingAs($this->fo)->postJson($url, $data)->assertForbidden();
        $first = $this->actingAs($member)->postJson($url, $data)->assertCreated()->json('id');
        $this->postJson($url, $data)->assertUnprocessable();
        $withdraw = $this->lossDecision($cycle, $first);
        $this->postJson("$url/actions/withdraw", ['reason' => ' '] + $withdraw)->assertUnprocessable();
        $this->actingAs($treasurer)->postJson("$url/actions/withdraw", $withdraw)->assertUnprocessable();
        $this->actingAs($member)->postJson("$url/actions/withdraw", $withdraw)->assertNoContent();
        $second = $this->postJson($url, $data)->assertCreated()->json('id');
        $this->postJson("$url/actions/withdraw", ['operation_key' => (string) Str::uuid()] + $withdraw)->assertUnprocessable();
        $this->actingAs($this->fo)->postJson("$url/actions/dismiss", $this->lossDecision($cycle, $second))->assertNoContent();
        $third = $this->actingAs($member)->postJson($url, $data)->assertCreated()->json('id');
        self::assertSame('withdrawn', ProjectIssue::findOrFail($first)->loss_state);
        self::assertSame('dismissed', ProjectIssue::findOrFail($second)->loss_state);
        self::assertSame($third, $cycle->issues()->unresolvedLoss()->sole()->id);
        DB::table('memberships')->where('user_id', $member->id)->update(['ended_on' => $this->today]);
        $this->postJson("$url/actions/withdraw", $this->lossDecision($cycle, $third))->assertNotFound();
        $this->denies(fn () => app(ProductionLosses::class)->decide($member, $project, $cycle, 'withdraw', $this->lossDecision($cycle, $third)));
        self::assertSame(ProductionCycleStatus::Growing, $cycle->refresh()->status);
    }

    public function test_loss_return_correction_reassignment_and_audit_rollback(): void
    {
        [$project, $cycle, $treasurer, $url, $data] = $this->lossFixture();
        $id = $this->actingAs($this->secretary)->postJson($url, $data)->assertCreated()->json('id');
        $stale = $this->lossDecision($cycle, $id, '0');
        $this->postJson("$url/actions/confirm", $stale)->assertForbidden();
        $this->actingAs($this->admin)->postJson("$url/actions/confirm", $stale)->assertForbidden();
        $this->denies(fn () => app(Issues::class)->assess($this->fo, $project, ProjectIssue::findOrFail($id), ProjectIssueSeverity::Low, 'Action', 'Follow'));
        $this->actingAs($this->fo)->postJson("$url/actions/return", $this->lossDecision($cycle, $id))->assertNoContent();
        $this->postJson("$url/actions/confirm", $this->lossDecision($cycle, $id, '0'))->assertUnprocessable();
        self::assertStringContainsString('production losses', implode(' ', app(ProjectStatusTransitions::class)->completionBlockers($project->refresh())));
        $revision = ['title' => 'Storm corrected'] + $data + $this->lossDecision($cycle, $id);
        $this->actingAs($treasurer)->postJson("$url/actions/resubmit", $revision)->assertUnprocessable();
        $this->actingAs($this->secretary)->postJson($url, $data)->assertUnprocessable();
        $this->postJson("$url/actions/resubmit", $revision)->assertNoContent();
        $blockers = app(ProjectStatusTransitions::class)->completionBlockers($project->fresh());
        self::assertStringContainsString('Resolve returned entries', implode(' ', $blockers));
        $audit = ProjectAuditLog::where('record_id', $id)->where('action', 'loss_resubmit')->sole();
        self::assertSame('Storm', $audit->old_values['title']);
        self::assertSame('Storm corrected', $audit->new_values['title']);
        $this->actingAs($this->fo)->postJson("$url/actions/confirm", $stale)->assertUnprocessable();
        $current = $this->lossDecision($cycle, $id, '0');
        DB::table('field_assignments')->where('field_officer_id', $this->fo->id)->update(['field_officer_id' => $this->formerFo->id]);
        $this->postJson("$url/actions/confirm", $current)->assertNotFound();
        $this->denies(fn () => app(ProductionLosses::class)->decide($this->fo, $project, $cycle, 'confirm', $current));
        $fail = true;
        ProjectAuditLog::creating(function ($log) use (&$fail, $id) {
            if ($fail && $log->record_id === $id && $log->action === 'loss_confirm') {
                $log->actor_id = null;
            }
        });
        $this->actingAs($this->formerFo)->postJson("$url/actions/confirm", $current)->assertInternalServerError();
        self::assertSame(ProductionCycleStatus::Growing, $cycle->refresh()->status);
        self::assertSame('pending', ProjectIssue::findOrFail($id)->loss_state);
        $fail = false;
        $this->postJson("$url/actions/confirm", $current)->assertNoContent();
        $this->postJson("$url/actions/confirm", $current)->assertNoContent();
        $this->postJson("$url/actions/confirm", $this->lossDecision($cycle, $id, '0'))->assertUnprocessable();
        self::assertSame(1, ProjectAuditLog::where('record_id', $id)->where('action', 'loss_confirm')->count());
        self::assertSame(ProductionCycleStatus::Lost, $cycle->refresh()->status);
        self::assertSame($this->secretary->id, ProjectIssue::findOrFail($id)->recorded_by);
        self::assertSame(0, $cycle->harvests()->count());
    }

    public function test_loss_rechecks_yield_after_harvest_and_correction_and_preserves_stock(): void
    {
        [$project, $cycle, $treasurer, $url, $data] = $this->lossFixture();
        $stock = ProjectStocking::where('cycle_id', $cycle->id)->sole();
        $id = $this->actingAs($this->secretary)->postJson($url, $data)->assertCreated()->json('id');
        $first = $this->lossDecision($cycle, $id, '0');
        $harvests = app(Harvests::class);
        $partial = $harvests->record($treasurer, $project, $cycle, ProjectHarvestKind::Partial, $this->today, '299');
        $this->actingAs($this->fo)->postJson("$url/actions/confirm", $first)->assertUnprocessable();
        $second = $this->lossDecision($cycle, $id, '299');
        $harvests->correct($this->admin, $project, $cycle, $partial, $this->today, '300', 'Scale corrected');
        self::assertTrue(ProjectIssue::findOrFail($id)->needs_reassessment);
        $this->postJson("$url/actions/confirm", $second)->assertUnprocessable();
        $this->postJson("$url/actions/confirm", $this->lossDecision($cycle, $id, '299'))->assertUnprocessable();
        $this->postJson("$url/actions/confirm", $this->lossDecision($cycle, $id, '300'))->assertNoContent();
        $result = $harvests->performance($treasurer, $project, $cycle);
        self::assertSame('300.000', $result['total_kg']);
        self::assertSame('completed', $result['status']);
        self::assertNull($result['final_harvest_date']);
        self::assertSame($this->today, $result['loss_closed_on']);
        self::assertSame($partial->id, $cycle->harvests()->sole()->id);
        self::assertSame($stock->getAttributes(), $stock->fresh()->getAttributes());
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        self::assertSame([], app(Issues::class)->flags($treasurer, $project)['loss_issue_ids']);
    }

    public function test_loss_final_harvest_supersedes_review_and_direct_confirmation_requires_findings(): void
    {
        [$project, $cycle, $treasurer, $url, $data] = $this->lossFixture();
        $direct = $this->lossDecision($cycle, null, '0') + ['incident_on' => $this->today];
        $this->actingAs($this->fo)->postJson("$url/actions/direct", ['reason' => ' '] + $direct)->assertUnprocessable();
        $id = $this->actingAs($treasurer)->postJson($url, $data)->assertCreated()->json('id');
        $stale = $this->lossDecision($cycle, $id, '0');
        $this->actingAs($this->fo)->postJson("$url/actions/direct", $direct)->assertUnprocessable();
        app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Final, $this->today, 20);
        $this->postJson("$url/actions/confirm", $stale)->assertUnprocessable();
        self::assertSame('superseded', ProjectIssue::findOrFail($id)->loss_state);
        self::assertNull($cycle->refresh()->loss_issue_id);
        self::assertSame(ProductionCycleStatus::Completed, $cycle->status);
        self::assertSame([], app(ProjectStatusTransitions::class)->completionBlockers($project->refresh()));
        $other = app(Stocking::class)->record($treasurer, $project, $cycle->unit, $project->inputs()->sole(), $this->today, 10, 'Restock');
        $path = $this->harvestCycleUrl($project, $other).'/production-loss/actions/direct';
        $this->postJson($path, $this->lossDecision($other, null, '0') + ['incident_on' => $this->today])->assertNoContent();
        self::assertSame(ProductionCycleStatus::Lost, $other->refresh()->status);
        self::assertSame($this->fo->id, $other->lossIssue->recorded_by);
        self::assertSame('Inspected remaining stock', $other->lossIssue->resolution);
    }
}
