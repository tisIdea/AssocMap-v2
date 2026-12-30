<?php

namespace Tests\ProjectPhase2A;

use App\Models\ProjectFinanceChange;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectIssue;
use App\Services\Project\Harvests;
use App\Services\Project\InputReceipts;
use App\Services\Project\Issues;
use App\Services\Project\Sites;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ProjectLegacyHttpScenarios
{
    public function test_legacy_http_finance_counts_verified_current_values_and_reserves_pending_stock(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest();
        $root = "/projects/{$project->id}";
        $allocations = $this->financeHarvestUrl($project, $harvest);
        $canonical = "$root/production/cycles/{$cycle->id}/finance";
        $payload = $this->salePayload('10') + ['buyer' => 'Private synthetic buyer'];
        $sale = $this->actingAs($treasurer)->postJson("$allocations/sales", $payload)->assertCreated()->json('id');
        $this->postJson("$allocations/sales", $payload)->assertCreated()->assertJsonPath('id', $sale);
        $this->postJson("$allocations/uses", $this->usePayload('20'))->assertCreated();
        $this->getJson("$root/production")->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.0.totals.gross_sales', '0.00')->assertJsonPath('data.0.totals.sold_kg', '0.00')
            ->assertJsonPath('data.0.remaining_kg', '70.00')->assertJsonPath('data.0.income_status', 'Harvest Without Sales')
            ->assertJsonCount(0, 'data.0.harvests.0.sales')->assertDontSee('Private synthetic buyer');
        $this->getJson($canonical)->assertOk()->assertJsonPath("available_kg.{$harvest->id}", '70.000')->assertJsonPath('net', null);
        $review = "$root/finance/sales/$sale/review";
        $decision = $this->reviewPayload($sale);
        $this->actingAs($this->fo)->postJson($review, $decision)->assertNoContent();
        $this->postJson($review, $decision)->assertNoContent();
        $this->getJson("$root/production")->assertOk()->assertJsonPath('data.0.totals.gross_sales', '1000.00')
            ->assertJsonPath('data.0.totals.sold_kg', '10.00')->assertJsonCount(1, 'data.0.harvests.0.sales')
            ->assertJsonMissingPath('data.0.harvests.0.sales.0.buyer')->assertJsonMissingPath('data.0.harvests.0.sales.0.evidence_key');
        $this->actingAs($this->secretary)->getJson("$root/production")->assertOk()
            ->assertJsonPath('data.0.totals.gross_sales', '1000.00')->assertJsonPath('data.0.remaining_kg', '70.00')
            ->assertJsonPath('data.0.harvests.0.sales.0.id', $sale)->assertJsonPath('data.0.harvests.0.uses.0.quantity_used', '20.000')
            ->assertJsonMissingPath('data.0.harvests.0.sales.0.buyer')->assertJsonMissingPath('data.0.harvests.0.sales.0.evidence_key');
        $this->actingAs($this->fo)->getJson("$root/activity-summary")->assertOk()->assertJsonPath('income.actual', '1000.00')->assertJsonPath('income_generating', true);
        $this->getJson($canonical)->assertOk()->assertJsonPath('gross', '1000.00')->assertJsonPath('income_status', 'Income Generating');
        $changes = "$root/finance/sales/$sale/changes";
        $proposal = $this->financeOperation(['entry_version' => ProjectHarvestSale::findOrFail($sale)->entry_version,
            'kind' => 'correction', 'unit_price' => '125', 'reason' => 'Corrected price']);
        $this->actingAs($this->admin)->postJson($changes, $proposal)->assertForbidden();
        $this->actingAs($treasurer)->postJson($changes, $proposal)->assertNoContent();
        $this->getJson("$root/activity-summary")->assertForbidden();
        $this->actingAs($this->fo)->getJson("$root/activity-summary")->assertOk()->assertJsonPath('income.actual', '1000.00')->assertJsonPath('income_generating', true);
        $this->getJson("$root/production")->assertOk()->assertJsonPath('data.0.remaining_kg', '70.00');
        $change = ProjectFinanceChange::where('sale_id', $sale)->sole();
        $this->actingAs($this->fo)->postJson("$changes/$change->id/decision", $this->financeOperation([
            'decision' => 'approve', 'reason' => 'Receipt checked',
        ]))->assertNoContent();
        $this->getJson("$root/activity-summary")->assertOk()->assertJsonPath('income.actual', '1250.00');
        $this->getJson($canonical)->assertOk()->assertJsonPath('gross', '1250.00')->assertJsonPath('net', null);
        $this->getJson("$root/production")->assertOk()->assertJsonPath('data.0.totals.gross_sales', '1250.00')
            ->assertJsonPath('data.0.remaining_kg', '70.00')->assertJsonCount(1, 'data.0.harvests.0.sales');
    }

    public function test_legacy_http_status_and_issue_flags_match_canonical_controls(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest();
        $site = $this->pin($project);
        $root = "/projects/{$project->id}";
        $issue = $this->actingAs($this->secretary)->postJson("$root/issues", ['category' => 'site', 'site_id' => $site->id] + $this->issuePayload())
            ->assertCreated()->json('id');
        $this->actingAs($this->fo)->postJson("$root/issues/$issue/assessment", [
            'operation_key' => Str::uuid()->toString(), 'severity' => 'critical', 'corrective_action' => 'Repair', 'follow_up' => 'Inspect',
        ])->assertNoContent();
        app(Sites::class)->flagDamage($this->fo, $project, $site, ProjectIssue::findOrFail($issue), $this->today, 'Damage');
        $flags = $this->getJson("$root/issues/flags")->assertOk()->json();
        $this->getJson("$root/activity-summary")->assertOk()->assertJsonPath('status', 'Ongoing')
            ->assertJsonPath('closure_eligible', false)->assertJsonPath('closure.can_review', false)
            ->assertJsonPath('closure.blockers.0', 'Finish all Growing cycles before completing the project.')
            ->assertJsonPath('issue_flags', $flags);
        $this->getJson("$root/site-readiness")->assertOk()->assertJsonFragment(['id' => $site->id, 'damaged' => true])
            ->assertDontSee('longitude')->assertDontSee('latitude');
        $this->actingAs($this->admin)->postJson("$root/status/suspend", $this->statusPayload($project))->assertNoContent();
        $this->getJson("$root/activity-summary")->assertOk()->assertJsonPath('status', 'Suspended')
            ->assertJsonPath('closure.blockers.0', 'Only an Ongoing project can be completed.');
        $this->withoutVite()->get("/admin$root?records=harvests")->assertOk()->assertSee($harvest->quantity)
            ->assertDontSee('A project visit is required');
        $this->postJson("/admin$root/close")->assertGone();
        $this->patchJson("$root/dates")->assertGone();
        $this->putJson("$root/production/{$harvest->cycle_id}/target")->assertGone();
        $this->postJson("$root/status/resume", $this->statusPayload($project, 'Reviewed', true))->assertUnprocessable();
        app(Issues::class)->resolve($this->fo, $project, ProjectIssue::findOrFail($issue), $this->today, 'Repairs checked');
        $this->postJson("$root/status/resume", $this->statusPayload($project, 'Reviewed', true))->assertNoContent();
        app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Final, $this->today, 20);
        $this->getJson("$root/activity-summary")->assertOk()->assertJsonPath('status', 'Ongoing')
            ->assertJsonPath('closure.can_review', false)->assertJsonPath('closure_eligible', false)
            ->assertJsonPath('closure.blockers.0', 'Inspect and clear outstanding site damage in Sites.')
            ->assertJsonPath('closure.requires_bfar_confirmation', true);
        $sale = $this->actingAs($treasurer)->postJson($this->financeHarvestUrl($project, $harvest).'/sales', $this->salePayload('1'))
            ->assertCreated()->json('id');
        $this->actingAs($this->admin)->getJson("$root/activity-summary")->assertOk()
            ->assertJsonPath('closure.blockers.0', 'Resolve pending and returned financial entries and change requests before completing the project.');
        $this->actingAs($this->fo)->postJson("$root/finance/sales/$sale/review", $this->reviewPayload($sale))->assertNoContent();
        $this->actingAs($this->admin)->postJson("$root/status/complete", $this->completionPayload($project))->assertUnprocessable()->assertSee('clear outstanding site damage');
        app(Sites::class)->clearDamage($this->fo, $project, $site, $this->today, 'Safety inspection passed');
        $this->actingAs($this->admin)->postJson("$root/status/complete", $this->completionPayload($project))->assertNoContent();
        $this->getJson("$root/activity-summary")->assertOk()->assertJsonPath('status', 'Completed');
        $this->actingAs($this->otherSecretary)->getJson("$root/production")->assertNotFound();
        $this->getJson("$root/status/audit")->assertNotFound();
        $this->actingAs($this->fo)->getJson("$root/status/audit")->assertForbidden();
        DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on')
            ->update(['field_officer_id' => $this->formerFo->id]);
        $this->getJson("$root/activity-summary")->assertNotFound();
        $this->getJson("$root/production")->assertNotFound();
        $this->getJson("$root/site-readiness")->assertNotFound();
    }

    public function test_legacy_http_receipts_feed_calendar_and_dashboard_exclude_replaced_amounts(): void
    {
        $this->withoutVite();
        $project = $this->approve();
        $input = $this->input($project);
        $root = "/projects/{$project->id}";
        $receipt = app(InputReceipts::class)->record($this->secretary, $project, $input, $this->today, 40, 'pieces', 'Private receiver');
        $replacement = app(InputReceipts::class)->correct($this->admin, $project, $input, $receipt, $this->today, 25, 'pieces', 'Correct receiver', 'Correction');
        $this->actingAs($this->fo)->getJson("$root/activity-summary")->assertOk()->assertJsonPath('delivery.actual', '25.00');
        $this->get("/field-officer$root/schedule?activity={$replacement->id}")->assertOk()
            ->assertViewHas('receipts', fn ($receipts) => $receipts->pluck('id')->all() === [$replacement->id]);
        $this->get('/field-officer')->assertOk()->assertViewHas('progress', fn ($progress) => $progress['received'] === '25');
        $this->get('/field-officer/timeline')->assertOk()->assertViewHas('rows', fn ($rows) => $rows->pluck('id')->all() === [$replacement->id]);
        $this->get('/field-officer/schedules?date='.$this->today)->assertOk()->assertViewHas('events', fn ($events) => $events->get($this->today)->pluck('id')->all() === [$replacement->id]);
        $memberUrl = "/member$root/activities/deliveries/{$replacement->id}";
        $this->actingAs($this->secretary)->get($memberUrl)->assertOk()->assertDontSee('Correct receiver')->assertDontSee('Private receiver');
        $this->get(route('member.activities', ['association' => $project->association_id, 'tab' => 'completed']))
            ->assertOk()->assertSee($input->item)->assertDontSee('Correct receiver');
        $this->actingAs($this->otherSecretary)->get($memberUrl)->assertNotFound();
        $this->actingAs($this->admin)->get("/admin$root?records=deliveries&activity={$input->id}")->assertOk()
            ->assertViewHas('receipts', fn ($receipts) => $receipts->pluck('id')->all() === [$replacement->id]);
        $training = Str::uuid()->toString();
        DB::table('project_trainings')->insert([
            'id' => $training, 'project_id' => $project->id, 'association_id' => $project->association_id,
            'title' => 'Synthetic completed training', 'held_on' => $this->today, 'recorded_by' => $this->fo->id,
        ]);
        $this->actingAs($this->fo)->get("/field-officer$root/schedule?type=trainings")->assertOk()->assertSee('Synthetic completed training');
        $this->get('/field-officer/schedules?date='.$this->today)->assertOk()->assertViewHas('events', fn ($events) => $events->get($this->today)->pluck('status', 'id')->get($training) === 'completed');
        $this->postJson("/field-officer$root/trainings")->assertGone();
        $this->putJson("/field-officer$root/trainings/$training/attendance")->assertGone();
        $this->actingAs($this->secretary)->putJson("/member$root/trainings/$training/attendance")->assertGone();
    }

    public function test_legacy_http_protected_finance_and_media_stay_out_of_public_output(): void
    {
        $this->withoutVite();
        [$project, , $treasurer, $harvest] = $this->financeHarvest();
        $site = $this->pin($project);
        $root = "/projects/{$project->id}";
        $sale = $this->actingAs($treasurer)->post($this->financeHarvestUrl($project, $harvest).'/sales',
            $this->salePayload('3') + ['buyer' => 'Private synthetic customer', 'evidence' => $this->pdf('sale evidence')], ['Accept' => 'application/json'])
            ->assertCreated()->json('id');
        $download = "$root/finance/sales/$sale/evidence";
        $this->get($download)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->otherSecretary)->getJson($download)->assertNotFound();
        $this->actingAs($treasurer)->getJson("$root/status/audit")->assertForbidden();
        auth('web')->forgetUser();
        $this->getJson($download)->assertUnauthorized();
        $this->getJson("$root/activity-summary")->assertUnauthorized();
        $this->getJson('/map/project-sites.geojson')->assertOk()->assertJsonMissing(['id' => $site->id])
            ->assertDontSee('Private synthetic customer')->assertDontSee('evidence_key');
        DB::table('municipalities')->where('id', $this->barangay->municipality_id)->update(['is_active' => true]);
        $profile = route('public.application.profile', [$this->barangay->municipality_id, $project->association_id]);
        $this->get($profile)->assertOk()->assertDontSee('Private synthetic customer')->assertDontSee('123.95')->assertDontSee($site->id);
    }
}
