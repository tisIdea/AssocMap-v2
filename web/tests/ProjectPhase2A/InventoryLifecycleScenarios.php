<?php

namespace Tests\ProjectPhase2A;

use App\Models\AssociationPosition;
use App\Models\ProjectAuditLog;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\AssociationOfficerService;
use App\Services\MembershipLifecycle;
use App\Services\Project\ApprovalImport;
use App\Services\Project\Finances;
use App\Services\Project\InputReceipts;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Stocking;
use App\Services\ProjectInputs;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait InventoryLifecycleScenarios
{
    private function inventoryChange(array $values = []): array
    {
        return $values + ['operation_key' => (string) Str::uuid()];
    }

    public function test_inventory_split_correct_verify_replay_conflict_and_readers(): void
    {
        $project = app(ApprovalImport::class)->import($this->fo, $this->association, $this->commodity, $this->pdf('split'), $this->review('1000'));
        $input = $this->input($project);
        $url = $this->receiptUrl($project, $input);
        $this->actingAs($this->secretary)->postJson($url, ['quantity' => 400] + $this->receiptPayload())->assertCreated();
        $delivery = ['quantity' => 800] + $this->receiptPayload();
        $held = $this->postJson($url, $delivery)->assertCreated()->assertJsonPath('accepted', '600.000')
            ->assertJsonPath('excess_quantity', '200.000')->assertJsonPath('excess_status', 'pending')->json('id');
        $this->postJson($url, $delivery)->assertCreated()->assertJsonPath('id', $held);
        $this->getJson($url)->assertJsonFragment(['id' => $held, 'reported_quantity' => '800.000'])->assertJsonPath('balance.available', '1000.000')->assertJsonPath('balance.verified_excess', '0.000');
        self::assertSame('1000.000', ProjectInputs::receiptEvents()->where('input.id', $input->id)->sum('quantity'));
        $actions = "$url/$held/actions";
        $change = $this->inventoryChange(['quantity' => '150', 'reason' => 'Physical count']);
        $this->postJson("$actions/correct_verify", $change)->assertForbidden();
        $this->actingAs($this->admin)->postJson("$actions/verify", $this->inventoryChange())->assertForbidden();
        $this->postJson("$url/$held/corrections", ['reason' => 'Bypass'] + $this->receiptPayload())->assertUnprocessable();
        $this->actingAs($this->formerFo)->postJson("$actions/verify", $this->inventoryChange())->assertNotFound();
        $this->actingAs($this->fo)->postJson("$actions/correct_verify", ['reason' => ' '] + $change)->assertUnprocessable();
        $id = $this->postJson("$actions/correct_verify", $change)->assertCreated()->assertJsonPath('accepted', '750.000')->json('id');
        $this->postJson("$actions/correct_verify", $change)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson("$actions/verify", $this->inventoryChange())->assertUnprocessable();
        $this->actingAs($this->secretary)->postJson("$actions/withdraw_excess", $this->inventoryChange(['reason' => 'Late']))->assertUnprocessable();
        $this->getJson($url)->assertOk()->assertJsonPath('balance.received', '1150.000')->assertJsonPath('balance.verified_excess', '150.000')
            ->assertJsonPath('balance.held_excess', '0.000')->assertJsonPath('balance.saad_accomplishment_percent', '115.00');
        self::assertSame('1000.000', $input->fresh()->approved_quantity);
        self::assertSame('1150.000', app(ProjectInputs::class)->records($project)->first()->received_quantity);
        self::assertSame('1150.000', app(Stocking::class)->eligibleInputs($this->fo, $project)->items()[0]->available);
        self::assertSame($this->secretary->id, ProjectInputReceipt::findOrFail($held)->recorded_by);
        $log = ProjectAuditLog::where('record_id', $id)->sole();
        self::assertSame($this->fo->id, $log->actor_id);
        self::assertSame('200.000', $log->old_values['excess_quantity']);
        self::assertSame('150.000', $log->new_values['excess_quantity']);
        $this->assertInventoryContention($delivery, ProjectInputReceipt::findOrFail($id));
    }

    public function test_inventory_return_reassignment_resubmission_suspension_and_withdrawal(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $url = $this->receiptUrl($project, $input);
        $delivery = ['quantity' => '5100'] + $this->receiptPayload();
        $id = $this->actingAs($this->secretary)->postJson($url, $delivery)->assertCreated()->json('id');
        $project->forceFill(['workflow_status' => ProjectStatus::Suspended])->save();
        $this->postJson($url, $this->receiptPayload())->assertUnprocessable();
        $change = $this->inventoryChange(['reason' => 'Recount']);
        $this->actingAs($this->fo)->postJson("$url/$id/actions/return_excess", $this->inventoryChange())->assertUnprocessable();
        $returned = $this->postJson("$url/$id/actions/return_excess", $change)->assertCreated()->assertJsonPath('accepted', '5000.000')->json('id');
        $this->postJson("$url/$returned/actions/verify", $this->inventoryChange())->assertUnprocessable();
        $project->forceFill(['workflow_status' => ProjectStatus::Ongoing])->save();
        $completion = app(ProjectStatusTransitions::class);
        self::assertStringContainsString('excess', implode(' ', $completion->completionBlockers($project)));
        self::assertStringContainsString('Resolve returned entries', implode(' ', $completion->completionBlockers($project)));
        $president = $this->lifecyclePresident();
        $vice = $this->lifecyclePresident('vice_president');
        $secretary = $this->association->memberships()->where('user_id', $this->secretary->id)->sole();
        app(MembershipLifecycle::class)->change($president, $this->association->id, $secretary->id, false, 'Synthetic vacancy');
        $resubmit = $this->inventoryChange(['quantity' => 80, 'reason' => 'Counted again']);
        $this->actingAs($vice)->postJson("$url/$returned/actions/resubmit", $resubmit)->assertUnprocessable();
        $pending = $this->postJson("$url/$returned/actions/resubmit", ['fallback_reason' => 'Secretary vacancy'] + $resubmit)
            ->assertCreated()->assertJsonPath('excess_status', 'pending')->json('id');
        self::assertStringContainsString('excess', implode(' ', $completion->completionBlockers($project)));
        self::assertStringContainsString('Resolve returned entries', implode(' ', $completion->completionBlockers($project)));
        $this->assertDatabaseHas('project_input_receipts', ['id' => $pending, 'recorded_by' => $vice->id, 'covered_role' => 'secretary', 'fallback_reason' => 'Secretary vacancy']);
        $successor = User::factory()->create();
        $incoming = $this->membershipRecord($this->association, ['user_id' => $successor->id]);
        app(AssociationOfficerService::class)->replace($this->fo, $this->association, AssociationPosition::Secretary, $incoming->id, app(AssociationOfficerService::class)->rosterRevision($this->association));
        $withdraw = "$url/$pending/actions/withdraw_excess";
        $this->postJson($withdraw, $change)->assertNotFound();
        $this->actingAs($this->formerSecretary)->postJson($withdraw, $change)->assertNotFound();
        $this->actingAs($this->otherSecretary)->postJson($withdraw, $change)->assertNotFound();
        $this->actingAs($successor)->postJson($withdraw, $this->inventoryChange())->assertUnprocessable();
        $this->postJson($withdraw, $change)->assertCreated()->assertJsonPath('excess_status', 'withdrawn');
        $this->getJson($url)->assertJsonPath('balance.received', '5000.000')->assertJsonPath('balance.held_excess', '0.000');
        self::assertSame([], $completion->completionBlockers($project));
        $this->actingAs($this->fo)->postJson("$url/$pending/actions/verify", $this->inventoryChange())->assertUnprocessable();
    }

    public function test_inventory_direct_excess_and_audit_failure_preserve_stock_and_attribution(): void
    {
        [$project, $input, $unit, $treasurer] = $this->production();
        $url = $this->receiptUrl($project, $input);
        $data = ['quantity' => 5000, 'fallback_reason' => 'Secretary unavailable'] + $this->receiptPayload();
        $this->actingAs($this->fo)->postJson($url, ['excess_explanation' => 'Extra bundle counted'] + $data)->assertUnprocessable();
        $reappoint = $this->vacateTestOffice('secretary');
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('excess_explanation');
        $this->postJson($url, ['excess_explanation' => 'Extra bundle counted'] + $data)->assertCreated()
            ->assertJsonPath('excess_status', 'direct')->assertJsonPath('accepted', '5000.000');
        $reappoint();
        $this->getJson($url)->assertJsonPath('balance.direct_excess', '100.000')->assertJsonPath('balance.verified_excess', '0.000');
        $id = $this->actingAs($this->secretary)->postJson($url, $this->receiptPayload())->assertCreated()->assertJsonPath('accepted', '0.000')->json('id');
        self::assertSame(2, ProjectInputs::receiptEvents()->where('input.id', $input->id)->count());
        $stock = app(Stocking::class);
        $this->denies(fn () => $stock->record($treasurer, $project, $unit, $input, $this->today, 5101, 'Pending'), 'Insufficient');
        $stock->record($treasurer, $project, $unit, $input, $this->today, 5100, 'Accepted');
        $fail = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $log) use (&$fail): void {
            if ($fail && $log->action === 'verify') {
                $log->actor_id = (string) Str::uuid();
            }
        });
        config(['app.debug' => false]);
        $key = $this->inventoryChange();
        $path = "$url/$id/actions/verify";
        $this->actingAs($this->fo)->postJson($path, $key)->assertInternalServerError();
        $fail = false;
        self::assertFalse(ProjectInputReceipt::where('replaces_receipt_id', $id)->exists());
        $this->getJson($url)->assertJsonPath('balance.available', '0.000')->assertJsonPath('balance.held_excess', '40.000');
        $this->postJson($path, $key)->assertCreated();
        $this->getJson($url)->assertJsonPath('balance.available', '40.000')->assertJsonPath('balance.utilized', '5100.000');
    }

    public function test_inventory_unused_purchase_withdrawal_replay_and_read_only_completion(): void
    {
        $project = $this->approve();
        $service = app(InputReceipts::class);
        $purchase = $service->recordAdditional($this->secretary, $project, 'Feed', ProjectInputCategory::Feed, 'kg', $this->today, 20, 'Receiver');
        $input = ProjectInput::findOrFail($purchase->input_id);
        $url = $this->receiptUrl($project, $input);
        $path = "$url/$purchase->id/actions/withdraw_purchase";
        $form = $this->inventoryChange(['reason' => 'Duplicate purchase']);
        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->actingAs($this->secretary)->postJson($path, $form)->assertUnprocessable();
        $this->postJson("$url/$purchase->id/actions/correct_purchase", ['quantity' => 5] + $form)->assertUnprocessable();
        $project->forceFill(['workflow_status' => ProjectStatus::Suspended])->save();
        $this->postJson($path, $this->inventoryChange())->assertUnprocessable();
        $id = $this->postJson($path, $form)->assertCreated()->json('id');
        $this->postJson($path, $form)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson("$url/$purchase->id/actions/correct_purchase", $this->inventoryChange(['quantity' => 5, 'reason' => 'Stale']))->assertUnprocessable();
        $this->getJson($url)->assertOk()->assertJsonPath('balance.available', '0.000');
        self::assertSame($this->secretary->id, $input->fresh()->voided_by);
        self::assertFalse(app(ProjectInputs::class)->records($project)->where('id', $input->id)->exists());
        $project->forceFill(['workflow_status' => ProjectStatus::Ongoing])->save();
        self::assertSame([], app(ProjectStatusTransitions::class)->completionBlockers($project));
    }

    public function test_inventory_withdrawn_purchase_keeps_preparation_expense_reviewable_but_not_investable(): void
    {
        [$project, , , $treasurer] = $this->production();
        $input = $this->extraStockInput($project, 'Purchased stock', 'pieces');
        $receipt = ProjectInputReceipt::where('input_id', $input->id)->sole();
        $finance = app(Finances::class);
        $expense = $finance->expense($treasurer, $project, $this->today, 'Purchase', 80, $input);
        $path = $this->receiptUrl($project, $input)."/$receipt->id/actions/withdraw_purchase";
        $this->actingAs($this->secretary)->postJson($path, $this->inventoryChange(['reason' => 'Cancelled']))->assertCreated();
        $expenses = $this->financeUrl($project).'/expenses';
        $this->actingAs($this->fo)->getJson("$expenses/pending")->assertOk()->assertJsonPath('data.0.id', $expense->id);
        $this->denies(fn () => $finance->invest($treasurer, $project, $this->today, expense: $expense));
        $this->postJson("$expenses/$expense->id/review", ['decision' => 'return', 'reason' => 'Check cancellation'] + $this->reviewPayload($expense->id))->assertNoContent();
        $finance->withdraw($treasurer, $project, $expense, 'Cancelled', null, null, $expense->fresh()->entry_version);
        $this->denies(fn () => $finance->expense($treasurer, $project, $this->today, 'Purchase', 80, $input));
        self::assertSame($input->id, $expense->fresh()->input_id);
    }

    public function test_inventory_receipt_retries_after_contention_recalculate_the_remaining_allocation(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $service = app(InputReceipts::class);
        $key = (string) Str::uuid();
        $delivery = fn () => $service->record($this->secretary, $project, $input, $this->today, 800, 'pieces', 'Receiver', operationKey: $key);
        $peer = $this->financeBlocker();
        $peer->beginTransaction();
        try {
            $peer->statement("SET LOCAL lock_timeout = '400ms'");
            $peer->statement('LOCK TABLE assocmap.project_input_receipts IN SHARE MODE');
            DB::statement("SET LOCAL lock_timeout = '400ms'");
            $delivery();
            self::fail('A blocked receipt must not succeed.');
        } catch (QueryException $error) {
            self::assertSame('55P03', $error->errorInfo[0]);
        } finally {
            $peer->rollBack();
            DB::purge('finance_blocker');
            DB::statement('SET LOCAL lock_timeout = DEFAULT');
        }
        self::assertFalse(DB::table('project_receipt_operations')->where('operation_key', $key)->exists());
        $service->record($this->secretary, $project, $input, $this->today, 4400, 'pieces', 'Receiver');
        $retry = $delivery();
        self::assertSame('600.000', $retry->quantity);
        self::assertSame('200.000', $retry->excess_quantity);
        self::assertSame($retry->id, $delivery()->id);
        DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on')
            ->update(['field_officer_id' => $this->formerFo->id]);
        $path = $this->receiptUrl($project, $input)."/$retry->id/actions/verify";
        $this->actingAs($this->fo)->postJson($path, $this->inventoryChange())->assertNotFound();
        $this->actingAs($this->formerFo)->postJson($path, $this->inventoryChange())->assertCreated();
        self::assertSame('5200.000', $service->balance($this->secretary, $project, $input)['received']);
    }

    private function assertInventoryContention(array $delivery, ProjectInputReceipt $revision): void
    {
        $peer = $this->financeBlocker();
        $operation = (array) DB::table('project_receipt_operations')->where('operation_key', $delivery['operation_key'])->sole();
        $operation['receipt_id'] = (string) Str::uuid();
        $competing = $revision->getAttributes();
        $competing['id'] = (string) Str::uuid();
        $competing['excess_status'] = 'withdrawn';
        $competing['quantity'] = '600.000';
        $competing['recorded_by'] = $this->secretary->id;
        foreach (['project_receipt_operations' => $operation, 'project_input_receipts' => $competing] as $table => $values) {
            $peer->beginTransaction();
            try {
                $peer->statement("SET LOCAL lock_timeout = '400ms'");
                $peer->table($table)->insert($values);
                self::fail('A competing receipt must wait for the original transaction.');
            } catch (QueryException $error) {
                self::assertSame('55P03', $error->errorInfo[0]);
            } finally {
                $peer->rollBack();
            }
        }
        DB::purge('finance_blocker');
    }

    public function test_inventory_purchased_stock_correction_preserves_dated_consumption_and_expense(): void
    {
        [$project, , $unit, $treasurer] = $this->production();
        $receipts = app(InputReceipts::class);
        $purchase = $receipts->recordAdditional($this->secretary, $project, 'Fingerlings', ProjectInputCategory::StockingMaterial,
            'pieces', $this->yesterday, 500, 'Receiver');
        $input = ProjectInput::findOrFail($purchase->input_id);
        $finance = app(Finances::class);
        $plan = $finance->invest($treasurer, $project, $this->today, 'Savings', 100);
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 300, 'Stock', investment: $plan);
        $expense = $finance->expense($treasurer, $project, $this->today, 'Purchase', 100, $input, $cycle);
        $url = $this->receiptUrl($project, $input);
        $form = $this->inventoryChange(['quantity' => '450', 'reason' => 'Supplier recount']);
        $path = "$url/$purchase->id/actions/correct_purchase";
        $this->actingAs($treasurer)->postJson($path, $form)->assertNotFound();
        $id = $this->actingAs($this->secretary)->postJson($path, $form)->assertCreated()->json('id');
        $this->getJson($url)->assertJsonPath('balance.available', '150.000')->assertJsonPath('balance.utilized', '300.000');
        $this->postJson("$url/$id/actions/correct_purchase", $this->inventoryChange(['quantity' => 299, 'reason' => 'Too low']))->assertUnprocessable();
        $this->postJson("$url/$id/actions/withdraw_purchase", $this->inventoryChange(['reason' => 'Used']))->assertUnprocessable();
        $this->postJson("$url/$id/actions/correct_purchase", $this->inventoryChange(['quantity' => 300, 'reason' => 'Consumed amount']))->assertCreated();
        $this->getJson($url)->assertJsonPath('balance.available', '0.000');
        self::assertSame('500.000', $purchase->fresh()->quantity);
        self::assertSame($input->id, $expense->fresh()->input_id);
        self::assertSame($cycle->id, $plan->fresh()->cycle_id);
        $this->assertDatabaseHas('project_stockings', ['cycle_id' => $cycle->id, 'input_id' => $input->id, 'quantity_used' => 300, 'voided_at' => null]);
    }
}
