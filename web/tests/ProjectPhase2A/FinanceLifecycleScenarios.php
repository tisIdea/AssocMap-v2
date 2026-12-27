<?php

namespace Tests\ProjectPhase2A;

use App\Models\FinanceAcceptance;
use App\Models\FinanceVerificationStatus;
use App\Models\HarvestUsePurpose;
use App\Models\ProjectExpense;
use App\Models\ProjectFinanceChange;
use App\Models\ProjectHarvestSale;
use App\Models\ProjectInputCategory;
use App\Models\User;
use App\Services\Project\Finances;
use App\Services\Project\InputReceipts;
use App\Services\Project\ProjectStatusTransitions;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait FinanceLifecycleScenarios
{
    private function financeOperation(array $fields = []): array
    {
        return $fields + ['operation_key' => (string) Str::uuid()];
    }

    public function test_finance_lifecycle_return_keeps_stock_then_verify_and_withdraw_exactly_once(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest();
        $url = $this->financeHarvestUrl($project, $harvest);
        $id = $this->actingAs($treasurer)->postJson("$url/sales", $this->salePayload('80'))->assertCreated()->json('id');
        $sale = ProjectHarvestSale::findOrFail($id);
        $path = $this->financeUrl($project)."/sales/$id";
        $summary = $this->productionUrl($project)."/cycles/{$cycle->id}/finance";
        $oldReview = $this->financeOperation(['decision' => 'verify', 'entry_version' => $id]);
        $this->actingAs($this->admin)->postJson("$path/review", $oldReview)->assertForbidden();
        $this->actingAs($this->fo)->postJson("$path/review", $this->financeOperation([
            'decision' => 'return', 'entry_version' => $id, 'reason' => 'Check the selling price',
        ]))->assertNoContent();
        $this->getJson($summary)->assertOk()->assertJsonPath('gross', '0.00')
            ->assertJsonPath("available_kg.{$harvest->id}", '20.000');
        $this->actingAs($treasurer)->postJson("$url/uses", $this->usePayload('20.001'))->assertUnprocessable();
        $returned = $sale->refresh()->entry_version;
        $this->postJson("$path/resubmissions", $this->financeOperation([
            'entry_version' => $returned, 'unit_price' => '150', 'reason' => 'Corrected price from receipt',
        ]))->assertNoContent();
        $this->actingAs($this->fo)->postJson("$path/review", $oldReview)->assertUnprocessable();
        $this->postJson("$path/review", $this->financeOperation([
            'decision' => 'verify', 'entry_version' => $sale->refresh()->entry_version,
        ]))->assertNoContent();
        $this->getJson($summary)->assertOk()->assertJsonPath('gross', '12000.00')
            ->assertJsonPath("available_kg.{$harvest->id}", '20.000');
        $this->assertDatabaseHas('project_harvest_sales', ['id' => $id, 'recorded_by' => $treasurer->id, 'acceptance_method' => 'independent']);

        $verified = $sale->refresh()->entry_version;
        $this->actingAs($treasurer)->postJson("$path/withdrawals", $this->financeOperation([
            'entry_version' => $verified, 'reason' => 'Cancelled sale',
        ]))->assertUnprocessable();
        $request = $this->financeOperation(['kind' => 'withdrawal', 'entry_version' => $verified, 'reason' => 'Cancelled sale']);
        $this->postJson("$path/changes", $request)->assertNoContent();
        $this->postJson("$path/changes", $request)->assertNoContent();
        $change = ProjectFinanceChange::where('sale_id', $id)->sole();
        $this->assertCompetingFinanceChangeWaits($change);
        $this->getJson($summary)->assertJsonPath('gross', '12000.00');
        $decision = $this->financeOperation(['decision' => 'approve', 'reason' => 'Confirmed cancellation']);
        $this->postJson("$path/changes/{$change->id}/decision", $decision)->assertForbidden();
        $this->actingAs($this->fo)->postJson("$path/changes/{$change->id}/decision", $decision)->assertNoContent();
        $this->postJson("$path/changes/{$change->id}/decision", $decision)->assertNoContent();
        $this->postJson("$path/changes/{$change->id}/decision", $this->financeOperation([
            'decision' => 'approve', 'reason' => 'Duplicate approval',
        ]))->assertUnprocessable();
        $this->getJson($summary)->assertJsonPath('gross', '0.00')->assertJsonPath("available_kg.{$harvest->id}", '100.000');
        self::assertSame(FinanceVerificationStatus::Voided, $sale->refresh()->status);
    }

    private function assertCompetingFinanceChangeWaits(ProjectFinanceChange $change): void
    {
        $blocker = $this->financeBlocker();
        $blocker->beginTransaction();
        try {
            $blocker->statement("SET LOCAL lock_timeout = '400ms'");
            $blocker->table('project_finance_changes')->insert([
                'id' => (string) Str::uuid(), 'project_id' => $change->project_id, 'sale_id' => $change->sale_id,
                'entry_version' => $change->entry_version, 'kind' => 'correction', 'reason' => 'Competing change',
                'proposed_values' => encrypt(['unit_price' => '160']), 'requested_by' => $change->requested_by,
            ]);
            self::fail('Two writes must contend for the same pending change slot.');
        } catch (QueryException $error) {
            self::assertSame('55P03', $error->errorInfo[0]);
        } finally {
            $blocker->rollBack();
            DB::purge('finance_blocker');
        }
    }

    public function test_finance_lifecycle_direct_acceptance_and_immediate_uses_keep_attribution(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest();
        $finances = app(Finances::class);
        $this->denies(fn () => $finances->sale($this->fo, $project, $harvest, $this->today, 9, 100), 'reason');
        $this->denies(fn () => $finances->sale($this->fo, $project, $harvest, $this->today, 9, 100, reason: 'Away'), 'occupied');
        $reappoint = $this->vacateTestOffice('treasurer');
        $sale = $finances->sale($this->fo, $project, $harvest, $this->today, 9, 100, reason: 'Treasurer unavailable');
        $reappoint();
        $use = $finances->useHarvest($treasurer, $project, $harvest, $this->today, 7, HarvestUsePurpose::Retained);
        self::assertSame(FinanceAcceptance::FieldOfficerDirect, $sale->acceptance_method);
        self::assertSame(FinanceAcceptance::ImmediateUse, $use->acceptance_method);
        self::assertNull($sale->reviewed_by);
        self::assertSame($this->fo->id, $sale->recorded_by);
        $this->denies(fn () => $finances->review($this->fo, $project, $sale, true));
        $finances->correct($this->fo, $project, $sale, ['unit_price' => '150'], 'Corrected receipt price');
        $summary = $finances->summary($treasurer, $project, $cycle);
        self::assertSame('1350.00', $summary['gross']);
        self::assertSame('84.000', $summary['available_kg'][$harvest->id]);
        self::assertSame('7.000', $summary['uses_kg']['retained']);
        $other = $finances->sale($treasurer, $project, $harvest, $this->today, 4, 100);
        $finances->review($this->fo, $project, $other, false, 'Check weight');
        $finances->correct($this->fo, $project, $other, ['quantity_sold' => '3.000'], 'Checked the scale note');
        self::assertSame($treasurer->id, $other->fresh()->recorded_by);
        self::assertSame(FinanceAcceptance::FieldOfficerDirect, $other->fresh()->acceptance_method);
    }

    public function test_finance_lifecycle_change_rechecks_stock_and_failed_approval_preserves_values(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest();
        $finances = app(Finances::class);
        $sale = $finances->sale($treasurer, $project, $harvest, $this->today, 80, 100);
        $finances->review($this->fo, $project, $sale, true);
        $sale->refresh();
        $finances->propose($treasurer, $project, $sale, 'correction', ['quantity_sold' => '95', 'unit_price' => '150'],
            'Corrected size', null, null, $sale->entry_version, null);
        $request = $finances->pendingChange($project, $sale);
        $other = $finances->sale($treasurer, $project, $harvest, $this->today, 15, 100);
        $this->denies(fn () => $finances->decideChange($this->fo, $project, $sale, $request->id, true, 'Checked', null), 'available kilograms');
        self::assertSame('8000.00', $finances->summary($treasurer, $project, $cycle)['gross']);
        self::assertSame('pending', $request->fresh()->status);
        $finances->withdraw($treasurer, $project, $other, 'No sale', null, null, $other->id);
        $this->assertDatabaseHas('project_harvest_sales', ['id' => $other->id, 'status' => 'voided']);
        DB::beginTransaction();
        try {
            $finances->decideChange($this->fo, $project, $sale, $request->id, true, 'Weight confirmed', null);
            self::assertSame('14250.00', $finances->summary($treasurer, $project, $cycle)['gross']);
        } finally {
            DB::rollBack();
        }
        self::assertSame('8000.00', $finances->summary($treasurer, $project, $cycle)['gross']);
        self::assertSame('pending', $request->fresh()->status);
        $finances->decideChange($this->fo, $project, $sale, $request->id, false, 'Use original weight', null);
        self::assertSame('declined', $request->fresh()->status);
        self::assertSame('80.000', $sale->fresh()->quantity_sold);
    }

    public function test_finance_lifecycle_treasurer_vacancy_substitutes_need_independent_review(): void
    {
        [$project, , $treasurer, $harvest] = $this->financeHarvest();
        DB::table('officer_terms')->where('association_id', $project->association_id)->where('position', 'treasurer')
            ->update(['starts_on' => $this->yesterday, 'ends_on' => $this->today]);
        $url = $this->financeHarvestUrl($project, $harvest).'/sales';
        $finances = app(Finances::class);

        foreach (['president', 'vice_president'] as $position) {
            $substitute = User::factory()->create();
            $this->assignOfficer($this->association, $substitute, $this->today, position: $position);
            $this->actingAs($substitute)->postJson($url, $this->salePayload('3'))->assertUnprocessable();
            $id = $this->postJson($url, $this->salePayload('3') + ['fallback_reason' => 'Treasurer position vacant'])
                ->assertCreated()->json('id');
            $sale = ProjectHarvestSale::findOrFail($id);
            self::assertSame(FinanceVerificationStatus::PendingVerification, $sale->status);
            self::assertSame($substitute->id, $sale->recorded_by);
            $finances->review($this->fo, $project, $sale, true);
            self::assertSame(FinanceAcceptance::Independent, $sale->fresh()->acceptance_method);
        }
        $this->actingAs($treasurer)->postJson($url, $this->salePayload('3'))->assertForbidden();
    }

    public function test_finance_lifecycle_replacement_expense_preserves_purchase_and_blocks_completion_until_valid(): void
    {
        [$project, $cycle, $treasurer] = $this->financeHarvest(final: true);
        $receipts = app(InputReceipts::class);
        $purchase = $receipts->recordAdditional($this->secretary, $project, 'Synthetic purchase', ProjectInputCategory::Feed, 'kg', $this->today, 20, 'Synthetic');
        $input = $purchase->input;
        $finances = app(Finances::class);
        $expense = $finances->expense($treasurer, $project, $this->today, 'Feed', 200, $input, $cycle);
        $completion = app(ProjectStatusTransitions::class);
        $finances->review($this->fo, $project, $expense, false, 'Wrong amount');
        self::assertNotEmpty($completion->completionBlockers($project->fresh()));
        $this->denies(fn () => $finances->expense($treasurer, $project, $this->today, 'Feed', 180, $input, $cycle), 'unlinked association purchase');
        $finances->withdraw($treasurer, $project, $expense, 'Replace expense', null, null, $expense->refresh()->entry_version);
        self::assertNotEmpty($completion->completionBlockers($project->fresh()));
        $replacement = $finances->expense($treasurer, $project, $this->today, 'Feed', 180, $input);
        $finances->review($this->fo, $project, $replacement, true);
        self::assertSame([], $completion->completionBlockers($project->fresh()));
        self::assertSame(2, ProjectExpense::where('input_id', $input->id)->count());
        self::assertSame('20.000', $purchase->fresh()->quantity);
        self::assertNull($input->fresh()->voided_at);
        self::assertSame($cycle->id, $expense->fresh()->cycle_id);
        self::assertSame($cycle->id, $replacement->cycle_id);
        $this->actingAs($treasurer)->get(route('member.projects.show', $project).'?tab=finance&finance_type=expenses&finance_entry='.$replacement->id)
            ->assertOk()->assertSee('Request correction')->assertSee('Independently verified');
    }
}
