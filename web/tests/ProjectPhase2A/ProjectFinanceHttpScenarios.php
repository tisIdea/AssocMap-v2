<?php

namespace Tests\ProjectPhase2A;

use App\Models\Association;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectExpense;
use App\Models\ProjectFinanceChange;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvest;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectHarvestSale;
use App\Models\User;
use App\Services\Project\ApprovalImport;
use App\Services\Project\Harvests;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Sites;
use App\Services\Project\Stocking;
use App\Services\Project\Units;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;

trait ProjectFinanceHttpScenarios
{
    public function test_finance_workspace_shows_investment_as_utilized_only_after_successful_stocking(): void
    {
        [$project, $saad, $unit, $treasurer] = $this->production();
        $purchase = $this->extraStockInput($project, 'Purchased fingerlings', 'pieces');
        $plan = $this->actingAs($treasurer)->postJson($this->financeUrl($project).'/investments', [
            'operation_key' => (string) Str::uuid(), 'planned_on' => $this->today, 'source' => 'Savings', 'amount' => '10000',
        ])->assertCreated()->json('id');
        $details = route('member.projects.show', [
            'project' => $project, 'tab' => 'finance', 'finance_type' => 'investments', 'finance_entry' => $plan,
        ]);
        $stock = $this->productionUrl($project)."/units/{$unit->id}/stocking";
        $this->postJson($stock, $this->stockPayload($saad) + ['investment_id' => $plan])->assertUnprocessable();
        $planned = $this->get($details)->assertOk();
        self::assertSame(2, substr_count($planned->getContent(), 'data-status="planned">Planned</span>'));

        $cycle = $this->postJson($stock, $this->stockPayload($purchase) + ['investment_id' => $plan])
            ->assertCreated()->json('id');
        $utilized = $this->get($details)->assertOk()->assertDontSee('data-status="planned"', false);
        self::assertSame(2, substr_count($utilized->getContent(), 'data-status="utilized">Utilized</span>'));
        $this->get(route('member.projects.show', [
            'project' => $project, 'tab' => 'production', 'cycle' => $cycle, 'cycle_finance' => 1, 'finance_type' => 'investments',
        ]))->assertOk()->assertSee('data-status="utilized">Utilized</span>', false);
        $this->actingAs($this->otherSecretary)->get($details)->assertNotFound();
    }

    public function test_finance_http_verified_gross_and_net_respect_pending_reservations(): void
    {
        [$project, , $unit, $treasurer] = $this->production();
        $input = $this->extraStockInput($project, 'Purchased fingerlings', 'pieces');
        $finance = $this->financeUrl($project);
        $plan = $this->actingAs($treasurer)->postJson("$finance/investments", [
            'operation_key' => (string) Str::uuid(), 'planned_on' => $this->today, 'source' => 'Savings', 'amount' => '9000',
        ])->assertCreated()->json('id');
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 50, 'Stock',
            investment: $project->investmentPlans()->findOrFail($plan));
        $harvest = app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Final, $this->today, 100);
        $url = $this->financeHarvestUrl($project, $harvest);
        $summary = $this->productionUrl($project)."/cycles/{$cycle->id}/finance";
        $sale = $this->postJson("$url/sales", $this->salePayload('40'))->assertCreated()->json('id');
        $use = $this->postJson("$url/uses", $this->usePayload('20'))->assertCreated()->json('id');
        $this->getJson($summary)->assertOk()->assertJsonPath("available_kg.{$harvest->id}", '40.000')
            ->assertJsonPath('gross', '0.00')->assertJsonPath('net', '0.00')->assertJsonPath('uses_kg.retained', '20.000')
            ->assertJsonPath('income_status', 'Harvest Without Sales');
        $this->postJson("$url/sales", $this->salePayload('40.001'))->assertUnprocessable();
        $this->postJson("$url/uses", $this->usePayload('40.001'))->assertUnprocessable();
        $expense = $this->postJson("$finance/expenses", $this->expensePayload('1000') + ['cycle_id' => $cycle->id])->assertCreated()->json('id');

        $this->actingAs($this->fo)->getJson("$finance/sales/pending")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $sale);
        $decision = $this->reviewPayload($sale);
        $this->postJson("$finance/sales/$sale/review", $decision)->assertNoContent();
        $this->postJson("$finance/sales/$sale/review", $decision)->assertNoContent();
        $this->postJson("$finance/sales/$sale/review", ['decision' => 'return', 'reason' => 'Changed'] + $decision)->assertUnprocessable();
        $this->postJson("$finance/sales/$sale/review", $this->reviewPayload($sale))->assertUnprocessable();
        $this->getJson($summary)->assertOk()->assertJsonPath('gross', '4000.00')->assertJsonPath('net', '4000.00')
            ->assertJsonPath('income_status', 'Income Generating')->assertJsonPath("available_kg.{$harvest->id}", '40.000');
        $this->postJson("$finance/expenses/$expense/review", $this->reviewPayload($expense))->assertNoContent();
        $this->getJson($summary)->assertOk()->assertJsonPath('gross', '4000.00')->assertJsonPath('net', '3000.00');
        $this->actingAs($treasurer)->postJson("$finance/investments", [
            'operation_key' => (string) Str::uuid(), 'planned_on' => $this->today, 'source' => 'Separate savings', 'amount' => '5000',
        ])->assertCreated();
        $this->getJson($summary)->assertOk()->assertJsonPath('net', '3000.00');
        self::assertSame(1, ProjectAuditLog::where('record_id', $sale)->where('action', 'finance_verified')->count());
        $this->getJson("$finance/uses/$use")->assertOk()->assertJsonPath('status', 'verified')->assertJsonPath('acceptance_method', 'immediate_use');

        $president = User::factory()->create();
        $this->assignOfficer($this->association, $president, $this->today, position: 'president');
        $this->actingAs($president)->getJson($summary)->assertOk()->assertJsonPath('net', '3000.00')->assertJsonPath("available_kg.{$harvest->id}", '40.000');
        $this->getJson("$finance/sales")->assertOk()->assertJsonPath('data.0.id', $sale);
        $this->getJson("$finance/sales/$sale")->assertOk()->assertJsonPath('quantity_sold', '40.000')->assertJsonMissingPath('buyer');
        $this->getJson("$finance/expenses/$expense")->assertOk()->assertJsonPath('amount', '1000.00');
        $this->getJson("$finance/investments/$plan")->assertOk()->assertJsonPath('amount', '9000.00');
        $this->getJson("$finance/sales/pending")->assertForbidden();
        $vicePresident = User::factory()->create();
        $this->assignOfficer($this->association, $vicePresident, $this->today, position: 'vice_president');
        $this->actingAs($vicePresident)->getJson($summary)->assertOk()->assertJsonPath('gross', '4000.00')->assertJsonPath("available_kg.{$harvest->id}", '40.000');
        $this->getJson("$finance/uses/$use")->assertOk()->assertJsonPath('quantity_used', '20.000');
    }

    public function test_finance_workspace_scopes_history_and_withholds_saad_amounts(): void
    {
        [$project, $cycle, $treasurer, $partial] = $this->financeHarvest();
        $final = app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Final, $this->today, '20');
        $base = route('member.projects.show', $project);
        $history = $base.'?tab=finance';
        $cycleView = $base.'?tab=production&cycle='.$cycle->id.'&cycle_finance=1';
        $this->actingAs($treasurer);
        $sale = $this->postJson($this->financeHarvestUrl($project, $partial).'/sales', $this->salePayload('10') + [
            'buyer' => 'Private workspace buyer',
        ])->assertCreated()->json('id');
        $lastSale = $this->postJson($this->financeHarvestUrl($project, $final).'/sales', $this->salePayload('2'))->assertCreated()->json('id');
        for ($number = 0; $number < 15; $number++) {
            $this->postJson($this->financeHarvestUrl($project, $partial).'/sales', $this->salePayload('1'))->assertCreated();
        }
        $unit = $project->units()->whereKeyNot($cycle->unit_id)->firstOrFail();
        $other = app(Stocking::class)->record($treasurer, $project, $unit, $this->input($project), $this->today, 10, 'Second unit');
        $otherHarvest = app(Harvests::class)->record($treasurer, $project, $other, ProjectHarvestKind::Partial, $this->today, '30');
        $otherSale = $this->postJson($this->financeHarvestUrl($project, $otherHarvest).'/sales', $this->salePayload('3'))->assertCreated()->json('id');
        $this->get($history)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee($otherSale)->assertDontSee('Private workspace buyer');
        $this->get($history.'&finance_page=2')->assertOk()->assertSee($sale)->assertSee($lastSale)->assertDontSee($otherSale);
        $this->get($cycleView.'&finance_page=2')->assertOk()->assertSee('120 kg')->assertSee($sale)->assertDontSee($otherSale)
            ->assertDontSee('Verified gross')->assertDontSee('Estimated cycle net');
        $this->get($cycleView.'&finance_entry='.$otherSale)->assertNotFound();
        $this->get($history.'&finance_view=pending')->assertNotFound();
        $this->get($history.'&finance_entry='.$sale)->assertOk()->assertSee('Private workspace buyer')->assertDontSee('₱1,000.00');
        $this->getJson($this->financeHarvestUrl($project, $partial).'?workspace=1')
            ->assertOk()->assertJsonPath('finance.available_kg', '75.000')->assertJsonPath('finance.can_record', true);
        $this->getJson($this->financeHarvestUrl($project, $final).'?workspace=1')
            ->assertOk()->assertJsonPath('finance.available_kg', '18.000')->assertJsonPath('finance.can_record', true);

        $this->actingAs($this->fo)->postJson($this->financeUrl($project)."/sales/$sale/review", $this->reviewPayload($sale))->assertNoContent();
        $president = User::factory()->create();
        $this->assignOfficer($this->association, $president, $this->today, position: 'president');
        $this->actingAs($president)->get($history.'&finance_entry='.$sale)->assertOk()->assertSee('Quantity sold')
            ->assertDontSee('Private workspace buyer')->assertDontSee('Record expense')->assertDontSee('Verify entry');
        $this->get($cycleView)->assertOk()->assertSee('120 kg')->assertDontSee($otherSale);
        $this->get($cycleView.'&finance_entry='.$otherSale)->assertNotFound();
        $this->getJson($this->financeUrl($project)."/sales/$sale")->assertOk()->assertJsonMissingPath('buyer')
            ->assertJsonMissingPath('review_reason')->assertJsonMissingPath('evidence_key');
        $this->getJson($this->financeHarvestUrl($project, $partial).'?workspace=1')->assertOk()
            ->assertJsonPath('finance.can_record', false)->assertJsonPath('finance.available_kg', '75.000');
        $this->getJson($this->productionUrl($project)."/cycles/{$cycle->id}/finance")->assertOk()
            ->assertJsonPath('gross', '1000.00')->assertJsonPath('net', null)->assertJsonPath("available_kg.{$partial->id}", '75.000');
    }

    public function test_finance_http_current_treasurer_and_fallback_permissions(): void
    {
        [$project, , $treasurer, $harvest] = $this->financeHarvest();
        $url = $this->financeHarvestUrl($project, $harvest);
        $finance = $this->financeUrl($project);
        $sale = $this->salePayload('5');
        $this->postJson("$url/sales", $sale)->assertUnauthorized();
        $this->actingAs($this->secretary)->postJson("$url/sales", $sale)->assertForbidden();
        $this->actingAs($this->otherSecretary)->postJson("$url/sales", $sale)->assertNotFound();
        $expired = User::factory()->create();
        $this->assignOfficer($this->association, $expired, $this->yesterday, $this->today, 'treasurer');
        $this->actingAs($expired)->postJson("$url/sales", $sale)->assertForbidden();
        $this->actingAs($treasurer)->postJson("$url/sales", $sale + ['recorded_by' => $this->fo->id, 'gross_revenue' => '900', 'status' => 'verified'])
            ->assertUnprocessable()->assertJsonValidationErrors(['recorded_by', 'gross_revenue', 'status']);
        $this->postJson("$url/sales", ['quantity_sold' => '0'] + $sale)->assertUnprocessable();
        $this->postJson("$url/sales", ['sale_date' => $this->future()] + $sale)->assertUnprocessable();
        $this->postJson("$url/sales", $sale + ['fallback_reason' => 'Cannot cover own role'])->assertUnprocessable();
        $id = $this->postJson("$url/sales", $sale)->assertCreated()->json('id');
        $this->postJson("$url/sales", $sale)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson("$url/sales", ['quantity_sold' => '6'] + $sale)->assertUnprocessable();
        $second = $this->postJson("$url/sales", $this->salePayload('5'))->assertCreated()->json('id');
        self::assertNotSame($id, $second);

        $this->actingAs($this->fo)->postJson("$url/sales", $sale)->assertUnprocessable();
        $covered = $sale + ['fallback_reason' => 'Treasurer away'];
        $this->postJson("$url/sales", $covered + ['fo_unavailable_reason' => 'Fabricated FO gap'])->assertUnprocessable();
        $this->postJson("$url/sales", $covered)->assertUnprocessable();
        $reappoint = $this->vacateTestOffice('treasurer');
        $foSale = $this->postJson("$url/sales", $covered)->assertCreated()->json('id');
        $reappoint();
        $this->getJson("$finance/sales/$foSale")->assertOk()->assertJsonPath('recorded_by', $this->fo->id)->assertJsonPath('covered_role', 'treasurer');
        $this->actingAs($this->admin)->postJson("$url/sales", $covered)->assertUnprocessable();
        $this->postJson("$url/sales", $covered + ['fo_unavailable_reason' => 'FO on leave'])->assertCreated();
        $assignment = DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on');
        $coverage = (array) $assignment->sole();
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        $assignment->delete();
        $this->postJson("$url/uses", $this->usePayload('2') + ['fallback_reason' => 'Treasurer unavailable'])->assertCreated();
        DB::table('field_assignments')->insert($coverage);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $assignment->update(['field_officer_id' => $this->formerFo->id]);
        $this->actingAs($this->fo)->postJson("$url/sales", $covered)->assertNotFound();
        $this->postJson("$finance/sales/$id/review", $this->reviewPayload($id))->assertNotFound();
        $this->actingAs($treasurer)->getJson("$finance/sales")->assertOk()->assertJsonCount(4, 'data');
    }

    public function test_finance_http_queue_enforces_independence_and_requires_submission_audit(): void
    {
        [$project, , $treasurer, $harvest] = $this->financeHarvest('30');
        $url = $this->financeHarvestUrl($project, $harvest);
        $finance = $this->financeUrl($project);
        $direct = $this->actingAs($treasurer)->postJson("$url/sales", $this->salePayload('10'))->assertCreated()->json('id');
        $reappoint = $this->vacateTestOffice('treasurer');
        $covered = $this->actingAs($this->fo)->postJson("$url/sales", $this->salePayload('5') + ['fallback_reason' => 'Treasurer away'])->assertCreated()->json('id');
        $reappoint();
        $legacy = new ProjectHarvestSale;
        $legacy->forceFill([
            'harvest_id' => $harvest->id, 'sale_date' => $this->today, 'quantity_sold' => '1',
            'unit_price' => '100', 'recorded_by' => $treasurer->id,
        ])->save();
        $this->getJson("$finance/sales/pending")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $direct);
        $this->postJson("$finance/sales/$covered/review", $this->reviewPayload($covered))->assertUnprocessable();
        $this->postJson("$finance/sales/$direct/review", ['decision' => 'return'] + $this->reviewPayload($direct))->assertUnprocessable();
        $return = ['decision' => 'return', 'reason' => 'Confirm weight'] + $this->reviewPayload($direct);
        $action = "$finance/sales/$direct";
        $this->postJson("$action/review", $return)->assertNoContent();
        $this->postJson("$action/review", $return)->assertNoContent();
        $this->getJson($action)->assertOk()->assertJsonPath('status', 'returned');
        $this->actingAs($treasurer)->postJson("$url/uses", ['purpose' => 'spoiled'] + $this->usePayload('18'))->assertUnprocessable();
        $this->actingAs($this->fo)->postJson("$finance/sales/{$legacy->id}/review", $this->reviewPayload($legacy->id))->assertUnprocessable();
        $this->getJson("$finance/sales/pending")->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->admin)->postJson("$action/review", $this->reviewPayload($direct))->assertForbidden();

        $this->vacateTestOffice('treasurer');
        $successor = User::factory()->create();
        $this->assignOfficer($this->association, $successor, $this->today, position: 'treasurer');
        $resubmit = ['operation_key' => (string) Str::uuid(), 'entry_version' => ProjectHarvestSale::findOrFail($direct)->entry_version,
            'quantity_sold' => '9', 'reason' => 'Confirmed corrected weight'];
        $this->actingAs($treasurer)->postJson("$action/resubmissions", $resubmit)->assertForbidden();
        $this->actingAs($successor)->postJson("$action/resubmissions", $resubmit)->assertNoContent();
        $this->postJson("$action/resubmissions", $resubmit)->assertNoContent();
        $this->getJson($action)->assertOk()->assertJsonPath('quantity_sold', '9.000')
            ->assertJsonPath('status', 'pending_verification')->assertJsonPath('recorded_by', $treasurer->id);
        $this->actingAs($this->fo)->postJson("$action/review", $this->reviewPayload($direct))->assertNoContent();
    }

    public function test_finance_http_failed_correction_request_preserves_official_values(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest('50');
        $url = $this->financeHarvestUrl($project, $harvest);
        $id = $this->actingAs($treasurer)->postJson("$url/sales", $this->salePayload('40') + ['buyer' => 'Synthetic buyer'])->assertCreated()->json('id');
        $details = $this->financeUrl($project)."/sales/$id";
        $this->actingAs($this->fo)->postJson("$details/review", $this->reviewPayload($id))->assertNoContent();
        $correction = ['operation_key' => (string) Str::uuid(), 'reason' => 'Correct receipt price', 'unit_price' => '80',
            'kind' => 'correction', 'entry_version' => ProjectHarvestSale::findOrFail($id)->entry_version];
        $this->actingAs($this->admin)->postJson("$details/changes", $correction)->assertForbidden();
        $fail = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $audit) use (&$fail, $id): void {
            if ($fail && $audit->action === 'finance_change_requested' && $audit->new_values['entry_id'] === $id) {
                $audit->actor_id = null;
            }
        });
        $this->actingAs($treasurer)->postJson("$details/changes", $correction)->assertInternalServerError();
        $this->assertDatabaseMissing('project_finance_changes', ['sale_id' => $id]);
        $this->getJson($details)->assertOk()->assertJsonPath('status', 'verified')->assertJsonPath('unit_price', '100.00');
        $fail = false;
        $this->postJson("$details/changes", $correction)->assertNoContent();
        $this->postJson("$details/changes", $correction)->assertNoContent();
        $this->getJson($this->productionUrl($project)."/cycles/{$cycle->id}/finance")
            ->assertOk()->assertJsonPath('gross', '4000.00');
    }

    public function test_finance_http_preparation_expenses_and_investments_enforce_purchase_links(): void
    {
        [$project, $donation, $unit, $treasurer] = $this->production();
        $finance = $this->financeUrl($project);
        $purchaseInput = $this->extraStockInput($project, 'Purchased stock', 'pieces');
        $expense = $this->expensePayload('50');
        $this->actingAs($treasurer)->postJson("$finance/expenses", $expense)->assertUnprocessable();
        $this->postJson("$finance/expenses", $expense + ['input_id' => $donation->id])->assertUnprocessable();
        $this->postJson("$finance/expenses", $expense + ['input_id' => $purchaseInput->id])->assertUnprocessable();
        $purchase = ['category' => 'Purchase', 'input_id' => $purchaseInput->id] + $expense;
        $id = $this->postJson("$finance/expenses", $purchase)->assertCreated()->json('id');
        $this->postJson("$finance/expenses", $purchase)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson("$finance/expenses", ['operation_key' => (string) Str::uuid()] + $purchase)->assertUnprocessable();
        $this->actingAs($this->fo)->getJson("$finance/expenses/pending")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->postJson("$finance/expenses/$id/review", $this->reviewPayload($id))->assertNoContent();
        $plan = ['operation_key' => (string) Str::uuid(), 'planned_on' => $this->today, 'expense_id' => $id];
        $this->actingAs($treasurer)->postJson("$finance/investments", $plan + ['amount' => '20', 'source' => 'Savings'])->assertUnprocessable();
        $planId = $this->postJson("$finance/investments", $plan)->assertCreated()->json('id');
        $this->postJson("$finance/investments", $plan)->assertCreated()->assertJsonPath('id', $planId);
        $this->postJson("$finance/investments", ['operation_key' => (string) Str::uuid()] + $plan)->assertUnprocessable();
        $this->getJson("$finance/investments/$planId")->assertOk()->assertJsonPath('expense_id', $id)->assertJsonPath('amount', null);
        $this->postJson("$finance/expenses/$id/changes", $this->financeOperation([
            'kind' => 'withdrawal', 'reason' => 'Replace the purchase expense',
            'entry_version' => ProjectExpense::findOrFail($id)->entry_version,
        ]))->assertNoContent();
        $change = ProjectFinanceChange::where('expense_id', $id)->sole();
        $this->actingAs($this->fo)->postJson("$finance/expenses/$id/changes/{$change->id}/decision", $this->financeOperation([
            'decision' => 'approve', 'reason' => 'Confirmed duplicate receipt',
        ]))->assertNoContent();
        $replacement = $this->actingAs($treasurer)->postJson("$finance/expenses", ['operation_key' => (string) Str::uuid()] + $purchase)
            ->assertCreated()->json('id');
        $this->postJson("$finance/investments", ['operation_key' => (string) Str::uuid(), 'expense_id' => $replacement] + $plan)->assertUnprocessable();
        $this->actingAs($this->fo)->postJson("$finance/expenses/$replacement/review", $this->reviewPayload($replacement))->assertNoContent();
        $this->actingAs($treasurer);
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $purchaseInput, $this->today, 20, 'Stocked',
            investment: $project->investmentPlans()->findOrFail($planId));
        $this->getJson($this->productionUrl($project)."/cycles/{$cycle->id}/finance")->assertOk()->assertJsonPath('net', '-50.00');
        app(ProjectStatusTransitions::class)->suspend($this->admin, $project, 'Review cycle', $this->today);
        $this->postJson("$finance/investments", [
            'operation_key' => (string) Str::uuid(), 'planned_on' => $this->today, 'source' => 'Savings', 'amount' => '20',
        ])->assertUnprocessable();
        $this->get(route('member.projects.show', ['project' => $project, 'tab' => 'finance']))
            ->assertOk()->assertSee('Record expense')->assertDontSee('Plan investment');
        $suspended = $this->postJson("$finance/expenses", $this->expensePayload('5') + ['cycle_id' => $cycle->id])->assertCreated()->json('id');
        $this->actingAs($this->fo)->postJson("$finance/expenses/$suspended/review", $this->reviewPayload($suspended))->assertNoContent();
        $this->actingAs($this->admin)->postJson("$finance/expenses/$suspended/corrections", [
            'operation_key' => (string) Str::uuid(), 'reason' => 'Updated receipt total', 'amount' => '7.25',
        ])->assertForbidden();
        $this->getJson("$finance/expenses/$suspended")->assertOk()->assertJsonPath('amount', '5.00')->assertJsonPath('status', 'verified');
    }

    public function test_finance_http_rejects_foreign_harvest_cycle_expense_and_evidence_ids(): void
    {
        [$project, $cycle, $treasurer] = $this->financeHarvest();
        $foreign = app(ApprovalImport::class)->import($this->admin, Association::query()->visibleTo($this->otherSecretary)->sole(),
            $this->commodity, $this->pdf('foreign finance'), $this->review());
        $site = $this->pin($foreign);
        app(Sites::class)->setReadiness($this->fo, $foreign, $site, true, 0, 'Site verified');
        $unit = app(Units::class)->create($this->fo, $foreign, $site, 'Foreign cage', 'Cage');
        app(Units::class)->inspect($this->fo, $foreign, $site, $unit, $this->today, 'Ready');
        $foreignCycle = app(Stocking::class)->register($this->admin, $foreign, $unit, $this->today, 20, 'Existing', ProjectFundingSource::Saad);
        $foreignHarvest = app(Harvests::class)->record($this->fo, $foreign, $foreignCycle, ProjectHarvestKind::Partial, $this->today, 30, reason: 'Treasurer away');
        $foreignSale = $this->actingAs($this->fo)->postJson($this->financeHarvestUrl($foreign, $foreignHarvest).'/sales', $this->salePayload('5')
            + ['fallback_reason' => 'Away'])->assertCreated()->json('id');
        $foreignExpense = $this->postJson($this->financeUrl($foreign).'/expenses', $this->expensePayload('5')
            + ['cycle_id' => $foreignCycle->id, 'fallback_reason' => 'Away'])->assertCreated()->json('id');

        $finance = $this->financeUrl($project);
        $this->actingAs($treasurer)->postJson($this->financeHarvestUrl($foreign, $foreignHarvest).'/sales', $this->salePayload('5'))->assertNotFound();
        $this->actingAs($this->admin)->postJson($this->productionUrl($project)."/cycles/{$cycle->id}/harvests/{$foreignHarvest->id}/sales", $this->salePayload('5'))->assertNotFound();
        $this->postJson("$finance/expenses", $this->expensePayload('5') + ['cycle_id' => $foreignCycle->id])->assertNotFound();
        $this->postJson("$finance/expenses", $this->expensePayload('5') + ['input_id' => $this->input($foreign)->id])->assertNotFound();
        $this->postJson("$finance/investments", ['operation_key' => (string) Str::uuid(), 'planned_on' => $this->today, 'expense_id' => $foreignExpense])->assertNotFound();
        $this->actingAs($this->fo)->postJson("$finance/expenses/$foreignExpense/review", $this->reviewPayload($foreignExpense))->assertNotFound();
        $this->getJson("$finance/sales/$foreignSale")->assertNotFound();
        $this->getJson("$finance/sales/$foreignSale/evidence")->assertNotFound();
        $this->getJson($this->productionUrl($project)."/cycles/{$foreignCycle->id}/finance")->assertNotFound();
    }

    public function test_finance_http_evidence_is_private_validated_and_replayed_without_uploading_again(): void
    {
        [$project, , $treasurer, $harvest] = $this->financeHarvest();
        $url = $this->financeHarvestUrl($project, $harvest).'/sales';
        $finance = $this->financeUrl($project);
        $sale = $this->salePayload('10') + ['buyer' => 'Synthetic buyer'];
        $text = UploadedFile::fake()->createWithContent('plain.txt', 'plain text');
        $disguised = new UploadedFile($text->getPathname(), 'claimed.pdf', 'application/pdf', test: true);
        $this->actingAs($treasurer)->post($url, $sale + ['evidence' => $disguised], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('evidence');
        $oversized = UploadedFile::fake()->createWithContent('oversized.pdf', "%PDF-1.4\n".str_repeat(' ', 5120 * 1024));
        $this->post($url, $sale + ['evidence' => $oversized], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('evidence');
        $file = $this->pdf('sale');
        $contents = file_get_contents($file->getPathname());
        $id = $this->post($url, $sale + ['evidence' => $file], ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->post($url, $sale + ['evidence' => $this->pdf('sale')], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('id', $id);
        $this->post($url, $sale + ['evidence' => $this->pdf('different sale')], ['Accept' => 'application/json'])->assertUnprocessable();
        self::assertCount(1, Storage::disk('local')->allFiles('project-sales'));
        $this->getJson("$finance/sales")->assertOk()->assertJsonMissingPath('data.0.buyer')->assertJsonMissingPath('data.0.evidence_key');
        $this->getJson("$finance/sales/$id")->assertOk()->assertJsonPath('has_evidence', true)
            ->assertJsonPath('buyer', 'Synthetic buyer')->assertJsonMissingPath('evidence_key');
        $download = "$finance/sales/$id/evidence";
        $response = $this->get($download)->assertOk()->assertDownload('sale-evidence.pdf')->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertSame($contents, $response->streamedContent());
        $this->actingAs($this->secretary)->getJson($download)->assertForbidden();
        $this->actingAs($this->otherSecretary)->getJson($download)->assertNotFound();
        $this->actingAs($this->formerFo)->getJson($download)->assertNotFound();
        $this->actingAs($this->fo)->get($download)->assertOk()->assertDownload('sale-evidence.pdf');
    }

    public function test_finance_http_storage_and_audit_failures_clean_up_uploads_including_outer_rollback(): void
    {
        [$project, , $treasurer, $harvest] = $this->financeHarvest();
        $url = $this->financeHarvestUrl($project, $harvest).'/sales';
        $sale = $this->salePayload('10');
        $submit = fn () => $this->post($url, $sale + ['evidence' => $this->pdf('rollback')], ['Accept' => 'application/json']);
        $disk = Storage::disk('local');
        $failedDisk = Mockery::mock($disk);
        $failedDisk->shouldReceive('putFileAs')->once()->andReturnUsing(function ($folder, $file, $name, $options) use ($disk): bool {
            $disk->putFileAs($folder, $file, $name, $options);

            return false;
        });
        Storage::set('local', $failedDisk);
        try {
            $this->actingAs($treasurer);
            $submit()->assertUnprocessable();
        } finally {
            Storage::set('local', $disk);
        }
        self::assertSame([], $disk->allFiles('project-sales'));
        self::assertSame(0, $harvest->sales()->count());

        $failAudit = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $audit) use (&$failAudit, $project): void {
            if ($failAudit && $audit->project_id === $project->id && $audit->action === 'finance_submitted') {
                $audit->actor_id = null;
            }
        });
        $submit()->assertInternalServerError();
        self::assertSame([], $disk->allFiles('project-sales'));
        self::assertSame(0, $harvest->sales()->count());
        $failAudit = false;

        $level = DB::transactionLevel();
        DB::beginTransaction();
        DB::beginTransaction();
        try {
            $id = $submit()->assertCreated()->json('id');
            self::assertCount(1, $disk->allFiles('project-sales'));
            DB::commit(); // The enclosing savepoint succeeds before its parent rolls back.
        } finally {
            DB::rollBack($level);
        }
        self::assertSame([], $disk->allFiles('project-sales'));
        self::assertNull(ProjectHarvestSale::find($id));
        self::assertSame(0, ProjectAuditLog::where('record_id', $id)->count());
        $retry = $submit()->assertCreated()->json('id');
        self::assertNotSame($id, $retry);
        self::assertCount(1, $disk->allFiles('project-sales'));
    }

    public function test_finance_http_allocation_waits_on_independent_backend_and_rechecks_balance(): void
    {
        [$project, , $treasurer, $harvest] = $this->financeHarvest('50');
        $url = $this->financeHarvestUrl($project, $harvest);
        $sale = $this->salePayload('40');
        $blocker = $this->financeBlocker();
        try {
            $blocker->beginTransaction();
            $blocker->statement("SET LOCAL lock_timeout = '400ms'");
            $blocker->statement('LOCK TABLE assocmap.project_harvest_sales IN SHARE MODE');
            DB::statement("SET LOCAL lock_timeout = '400ms'");
            Log::spy();
            $this->actingAs($treasurer)->postJson("$url/sales", $sale)->assertInternalServerError();
            Log::shouldHaveReceived('error')->with('Association database request failed.', Mockery::on(
                fn (array $details) => $details['sqlstate'] === '55P03' && $details['route'] === 'projects.finance.sales.store',
            ))->once();
            self::assertSame(0, $harvest->sales()->count());
        } finally {
            $blocker->rollBack();
            DB::purge('finance_blocker');
            DB::statement('SET LOCAL lock_timeout = DEFAULT');
        }
        $id = $this->postJson("$url/sales", $sale)->assertCreated()->json('id');
        $this->postJson("$url/sales", $sale)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson("$url/uses", $this->usePayload('10.001'))->assertUnprocessable();
        $this->postJson("$url/uses", $this->usePayload('10'))->assertCreated();
        self::assertSame(1, $harvest->sales()->count());
        self::assertSame(1, $harvest->uses()->count());
    }

    private function financeBlocker(): Connection
    {
        $config = config('database.connections.pgsql');
        self::assertSame(['pgsql', '127.0.0.1', '55433', 'assocmap_phase1_test', 'disable'], array_map(fn ($key) => $config[$key], ['driver', 'host', 'port', 'database', 'sslmode']));
        self::assertEmpty($config['url'] ?? null);
        config(['database.connections.finance_blocker' => $config]);
        $blocker = DB::connection('finance_blocker');
        $target = $blocker->selectOne('select current_database() as db, host(inet_server_addr()) as host, inet_server_port() as port, pg_backend_pid() as pid');
        self::assertSame(['assocmap_phase1_test', '127.0.0.1', 55433], [$target->db, $target->host, $target->port]);
        self::assertNotSame(DB::selectOne('select pg_backend_pid() as pid')->pid, $target->pid);

        return $blocker;
    }

    public function test_finance_http_completed_projects_allow_history_and_legacy_writes_are_gone(): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest(final: true);
        $finance = $this->financeUrl($project);
        $url = $this->financeHarvestUrl($project, $harvest);
        $form = $this->salePayload('10');
        $sale = $this->actingAs($treasurer)->postJson("$url/sales", $form)->assertCreated()->json('id');
        $use = $this->postJson("$url/uses", $this->usePayload('1'))->assertCreated()->json('id');
        $base = $this->productionUrl($project)."/harvests/{$harvest->id}";
        $this->postJson("$base/sales", $form)->assertGone();
        $this->putJson("$base/sales/$sale", $form)->assertGone();
        $this->postJson("$base/uses", $this->usePayload('1'))->assertGone();
        $this->putJson("$base/uses/$use", $this->usePayload('1'))->assertGone();
        $this->actingAs($this->fo)->postJson("/field-officer/projects/{$project->id}/harvests/{$harvest->id}/sales", $form)->assertGone();
        $this->actingAs($this->admin)->postJson("/admin/projects/{$project->id}/harvests/{$harvest->id}/sales", $form)->assertGone();
        self::assertSame('10.000', ProjectHarvestSale::findOrFail($sale)->quantity_sold);
        $this->actingAs($this->fo)->postJson("$finance/sales/$sale/review", $this->reviewPayload($sale))->assertNoContent();
        $this->getJson("$finance/uses/$use")->assertOk()->assertJsonPath('acceptance_method', 'immediate_use');
        app(ProjectStatusTransitions::class)->complete($this->admin, $project, 'Confirmed', $this->today, true);
        $this->actingAs($treasurer)->postJson("$finance/sales/$sale/changes", [
            'operation_key' => (string) Str::uuid(), 'kind' => 'correction', 'unit_price' => '80', 'reason' => 'Change',
            'entry_version' => ProjectHarvestSale::findOrFail($sale)->entry_version,
        ])->assertUnprocessable();
        $this->actingAs($this->fo);
        $this->getJson("$finance/sales/pending")->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($treasurer)->postJson("$url/sales", $this->salePayload('5'))->assertUnprocessable();
        $this->postJson("$url/sales", $form)->assertCreated()->assertJsonPath('id', $sale);
        $this->getJson($this->productionUrl($project)."/cycles/{$cycle->id}/finance")->assertOk()->assertJsonPath('gross', '1000.00')
            ->assertJsonPath('net', null);
    }

    public function test_finance_workspace_rejects_zero_and_voided_harvest_allocations(): void
    {
        [$project, $cycle, $treasurer, $partial] = $this->financeHarvest();
        $voided = app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Partial, $this->today, '9');
        $voided->forceFill(['voided_at' => now(), 'voided_by' => $this->admin->id, 'void_reason' => 'Historical synthetic void'])->save();
        $base = $this->productionUrl($project)."/cycles/{$cycle->id}";
        $loss = $this->actingAs($this->secretary)->postJson("$base/production-loss", [
            'incident_on' => $this->today, 'title' => 'Synthetic loss', 'description' => 'Destroyed remaining stock',
        ])->assertCreated()->json('id');
        $this->actingAs($treasurer)->postJson("$base/harvests", $this->harvestPayload('final', '0') + [
            'loss_issue_id' => $loss,
        ])->assertUnprocessable();
        $this->confirmRemaining($cycle, $loss);
        self::assertSame($partial->id, $cycle->harvests()->effective()->sole()->id);
        $this->postJson("$base/harvests/$loss/sales", $this->salePayload('1'))->assertNotFound();
        $this->getJson("$base/harvests/{$voided->id}?workspace=1")->assertOk()->assertJsonPath('finance', null);
        $this->postJson("$base/harvests/{$voided->id}/sales", $this->salePayload('1'))->assertUnprocessable();
        $this->postJson("$base/harvests/{$voided->id}/uses", $this->usePayload('1'))->assertUnprocessable();
        $sale = $this->postJson("$base/harvests/{$partial->id}/sales", $this->salePayload('1'))->assertCreated()->json('id');
        $this->actingAs($this->admin)->getJson("$base/harvests/{$partial->id}?workspace=1")
            ->assertOk()->assertJsonPath('finance.available_kg', '99.000');
        $this->postJson("$base/harvests/{$partial->id}/corrections", [
            'operation_key' => (string) Str::uuid(), 'harvest_date' => $this->today, 'quantity' => '101', 'reason' => 'Dependent sale exists',
        ])->assertUnprocessable();
        $this->getJson($this->financeUrl($project)."/sales/$sale")->assertOk()->assertJsonPath('quantity_sold', '1.000');
    }

    private function financeHarvest(string $kg = '100', bool $final = false): array
    {
        [$project, $input, $unit, $treasurer] = $this->production();
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 20, 'Stocked');
        $harvest = app(Harvests::class)->record($treasurer, $project, $cycle,
            $final ? ProjectHarvestKind::Final : ProjectHarvestKind::Partial, $this->today, $kg);

        return [$project, $cycle, $treasurer, $harvest];
    }

    private function financeHarvestUrl(Project $project, ProjectHarvest $harvest): string
    {
        return $this->productionUrl($project)."/cycles/{$harvest->cycle_id}/harvests/{$harvest->id}";
    }

    private function financeUrl(Project $project): string
    {
        return "/projects/{$project->id}/finance";
    }

    private function salePayload(string $kg): array
    {
        return ['operation_key' => (string) Str::uuid(), 'sale_date' => $this->today, 'quantity_sold' => $kg, 'unit_price' => '100'];
    }

    private function usePayload(string $kg): array
    {
        return ['operation_key' => (string) Str::uuid(), 'used_on' => $this->today, 'quantity_used' => $kg, 'purpose' => 'retained'];
    }

    private function expensePayload(string $amount): array
    {
        return ['operation_key' => (string) Str::uuid(), 'incurred_on' => $this->today, 'amount' => $amount, 'category' => 'Operating expense'];
    }

    private function reviewPayload(string $entry): array
    {
        $version = ProjectHarvestSale::find($entry)?->entry_version
            ?? ProjectExpense::find($entry)?->entry_version ?? $entry;

        return ['operation_key' => (string) Str::uuid(), 'decision' => 'verify', 'entry_version' => $version];
    }
}
