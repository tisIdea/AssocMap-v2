<?php

namespace Tests\ProjectPhase2A;

use App\Models\Association;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectStatus;
use App\Services\Project\ApprovalImport;
use App\Services\Project\InputReceipts;
use App\Services\Project\Stocking;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

trait ProjectReceiptHttpScenarios
{
    public function test_calendar_shows_effective_delivery_receipts_and_actual_delivery_dates(): void
    {
        $this->requireReceiptOperationSchema();
        $project = $this->approve();
        $input = $this->input($project);
        $receipts = $this->receiptUrl($project, $input);
        $filter = ['type' => 'deliveries', 'date' => $this->today, 'project' => $project->id];
        $calendar = route('field-officer.workspace.schedules', $filter);
        $inputDetails = route('field-officer.projects.schedule', ['project' => $project, 'activity' => $input->id]);

        $this->actingAs($this->fo)->get($inputDetails)->assertOk()
            ->assertSee('<dt>Delivery date</dt>', false)->assertDontSee('Scheduled delivery date')->assertDontSee('Schedule this input');
        $data = $this->receiptPayload();
        $first = $this->actingAs($this->secretary)->postJson($receipts, $data)->assertCreated()->json('id');
        $this->postJson($receipts, $data)->assertCreated()->assertJsonPath('id', $first);
        $reappoint = $this->vacateTestOffice('secretary');
        $second = $this->actingAs($this->fo)->postJson($receipts, ['quantity' => '7.125', 'fallback_reason' => 'Secretary unavailable'] + $this->receiptPayload())
            ->assertCreated()->json('id');
        $reappoint();

        $this->get($calendar)->assertOk()->assertSee($project->project_name)->assertSee($input->item)
            ->assertSee('40.000 pieces')->assertSee('7.125 pieces')->assertSee('Quantity received')->assertSee('Delivery date')
            ->assertSee('data-state="Received"', false)->assertSee('datetime="'.$this->today.'"', false)
            ->assertViewHas('events', fn ($events) => $events->get($this->today)->pluck('id')->sort()->values()->all() === collect([$first, $second])->sort()->values()->all());
        $this->actingAs($this->formerFo)->get($calendar)->assertNotFound();
        $this->actingAs($this->otherSecretary)->get(route('member.workspace.schedules', $filter))->assertNotFound();
        $this->actingAs($this->secretary)->get(route('member.workspace.schedules', $filter))->assertOk()
            ->assertSee('7.125 pieces')->assertDontSee('Synthetic receiver');

        $correctedDate = now('Asia/Manila')->subDays(2)->toDateString();
        $this->actingAs($this->admin)->postJson("$receipts/$first/corrections", [
            'quantity' => '35', 'received_on' => $correctedDate, 'reason' => 'Correct count and date',
        ] + $this->receiptPayload())->assertCreated();
        $this->postJson("$receipts/$second/corrections", ['quantity' => '0', 'reason' => 'Receipt entered in error'] + $this->receiptPayload())
            ->assertCreated();

        $this->actingAs($this->fo)->get(route('field-officer.workspace.schedules', ['date' => $correctedDate] + $filter))
            ->assertOk()->assertSee('35.000 pieces')->assertDontSee('40.000 pieces')->assertDontSee('7.125 pieces')
            ->assertViewHas('events', fn ($events) => $events->keys()->all() === [$correctedDate]);
        $this->get($inputDetails)->assertOk()->assertSee('<dt>Delivery date</dt><dd>'.$correctedDate.'</dd>', false)
            ->assertDontSee('Scheduled delivery date')->assertDontSee('Actual delivery date');
    }

    public function test_receipt_workspace_reads_authoritative_balances_and_separates_funding(): void
    {
        $this->requireReceiptOperationSchema();
        $project = app(ApprovalImport::class)->import(
            $this->fo, $this->association, $this->commodity, $this->pdf('inventory-workspace'), $this->review('8500'),
        );
        $input = $this->input($project);
        $history = $this->receiptUrl($project, $input);
        $inventory = "/projects/{$project->id}/inputs";
        $details = route('member.projects.show', ['project' => $project, 'tab' => 'inputs']);

        $this->actingAs($this->secretary)->get($details)->assertOk()
            ->assertSee('Inputs and Inventory')->assertSee('Add Association-Funded Input');
        $first = ['quantity' => '5000'] + $this->receiptPayload();
        $id = $this->postJson($history, $first)->assertCreated()->json('id');
        $this->postJson($history, $first)->assertCreated()->assertJsonPath('id', $id);
        $this->getJson($inventory.'?workspace=1')->assertOk()
            ->assertJsonPath('data.0.remaining_approved', '3500.000')
            ->assertJsonPath('data.0.balance.receipt_status', 'partially_received')
            ->assertJsonPath('data.0.balance.saad_accomplishment_percent', '58.82');
        $this->postJson($history, ['quantity' => '3500'] + $this->receiptPayload())->assertCreated();
        $this->getJson($inventory.'?workspace=1')->assertOk()
            ->assertJsonPath('data.0.balance.receipt_status', 'fully_received')
            ->assertJsonPath('data.0.balance.saad_accomplishment_percent', '100.00');
        $held = $this->postJson($history, ['quantity' => '500'] + $this->receiptPayload())->assertCreated()
            ->assertJsonPath('accepted', '0.000')->assertJsonPath('excess_status', 'pending')->json('id');
        $this->postJson($inventory.'/additional', [
            'item' => 'Supplementary Feeds', 'category' => ProjectInputCategory::Feed->value, 'unit' => 'bags',
        ] + $this->receiptPayload())->assertCreated();
        $this->getJson($inventory.'?workspace=1')->assertOk()
            ->assertJsonFragment(['item' => 'Supplementary Feeds', 'funding_source' => 'association'])
            ->assertJsonFragment(['item' => 'Fingerlings', 'approved_quantity' => '8500.000'])
            ->assertJsonFragment(['receipt_status' => 'fully_received', 'saad_accomplishment_percent' => '100.00', 'held_excess' => '500.000'])
            ->assertJsonFragment(['receipt_status' => 'received', 'saad_accomplishment_percent' => null]);
        $this->getJson($history.'?workspace=1')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.can_correct', false)
            ->assertJsonPath('data.0.recorder_name', $this->secretary->first_name.' '.$this->secretary->last_name);
        $this->actingAs($this->fo)->postJson("$history/$held/actions/verify", ['operation_key' => (string) Str::uuid()])->assertCreated();
        $this->getJson($inventory.'?workspace=1')->assertOk()
            ->assertJsonFragment(['receipt_status' => 'excess_received', 'saad_accomplishment_percent' => '105.88']);
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
        self::assertNull($project->actual_start_date);
        self::assertSame(0, $project->cycles()->count());
    }

    public function test_http_inventory_and_receipt_history_are_scoped_and_calculate_balance(): void
    {
        [$project, $input, $unit, $treasurer] = $this->production();
        $url = $this->receiptUrl($project, $input);
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->otherSecretary)->getJson($url)->assertNotFound();
        $this->postJson($url, $this->receiptPayload())->assertNotFound();
        $this->actingAs($this->formerFo)->getJson("/projects/{$project->id}/inputs")->assertForbidden();
        $this->actingAs($this->formerSecretary)->getJson($url)->assertOk()->assertJsonPath('data.0.quantity', '100.000');
        $this->actingAs($treasurer)->postJson("/projects/{$project->id}/inputs/additional", [])->assertForbidden();
        $this->postJson($url, $this->receiptPayload())->assertNotFound();
        $this->getJson($url.'?workspace=1')->assertOk()->assertJsonPath('data.0.can_correct', false)
            ->assertJsonMissingPath('data.0.fallback_reason')->assertJsonMissingPath('data.0.correction_reason');

        app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 20, 'Synthetic');
        $feed = app(InputReceipts::class)->recordAdditional(
            $this->secretary, $project, 'Synthetic feed', ProjectInputCategory::Feed, 'bags', $this->today, 2, 'Synthetic',
        );
        $this->getJson("/projects/{$project->id}/inputs")->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.0.approved_quantity', '5000.000')
            ->assertJsonPath('data.0.balance.received', '100.000')
            ->assertJsonPath('data.0.balance.utilized', '20.000')
            ->assertJsonPath('data.0.balance.available', '80.000')
            ->assertJsonPath('data.0.balance.receipt_status', 'partially_received')
            ->assertJsonPath('data.0.balance.stocking_status', 'partially_stocked')
            ->assertJsonPath('data.0.balance.saad_accomplishment_percent', '2.00')
            ->assertJsonPath('data.1.id', $feed->input_id)
            ->assertJsonPath('data.1.balance.stocking_status', null)
            ->assertJsonPath('data.1.balance.saad_accomplishment_percent', null)
            ->assertJsonMissingPath('data.0.receiver_name');
        $this->actingAs($this->secretary)->getJson($url)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.recorded_by', $this->secretary->id)
            ->assertJsonPath('data.0.received_on', $this->yesterday)
            ->assertJsonPath('balance.available', '80.000');
    }

    public function test_http_receipts_reject_invalid_input_status_and_unjustified_fallback(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $url = $this->receiptUrl($project, $input);
        $data = $this->receiptPayload();
        $this->actingAs($this->secretary);
        foreach (['2026-02-30', $this->future()] as $date) {
            $this->postJson($url, ['received_on' => $date] + $data)
                ->assertUnprocessable()->assertJsonValidationErrors('received_on');
        }
        $this->postJson($url, ['operation_key' => 'invalid'] + $data)->assertUnprocessable()->assertJsonValidationErrors('operation_key');
        $this->postJson($url, ['quantity' => '0'] + $data)->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->postJson($url, ['unit' => 'kg'] + $data)->assertUnprocessable()->assertJsonValidationErrors('receipt');
        $this->postJson($url, ['fallback_reason' => 'Use fallback'] + $data)->assertUnprocessable();
        $this->actingAs($this->fo)->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('receipt');
        $this->postJson($url, ['fallback_reason' => 'Away', 'fo_unavailable_reason' => 'Also away'] + $data)->assertUnprocessable();
        $this->actingAs($this->admin)->postJson($url, ['fallback_reason' => 'Secretary away'] + $data)->assertUnprocessable();

        $receipt = app(InputReceipts::class)->record($this->secretary, $project, $input, $this->today, 1, 'pieces', 'Synthetic');
        $correction = "$url/{$receipt->id}/corrections";
        $this->postJson($correction, $data)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->actingAs($this->secretary)->postJson($correction, ['reason' => 'Correction'] + $data)->assertForbidden();
        $project->forceFill(['workflow_status' => ProjectStatus::Suspended])->save();
        $additional = ['item' => 'Supplementary feed', 'category' => ProjectInputCategory::Feed->value] + $data;
        $additionalUrl = "/projects/{$project->id}/inputs/additional";
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('receipt');
        $this->postJson($additionalUrl, $additional)->assertUnprocessable()->assertJsonValidationErrors('receipt');
        $this->actingAs($this->admin)->postJson($correction, ['reason' => 'Correction'] + $data)->assertCreated();
        $this->getJson($url.'?workspace=1')->assertOk()->assertJsonFragment(['can_correct' => true]);
        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->actingAs($this->secretary)->getJson($url)->assertOk()->assertJsonCount(2, 'data');
        $this->postJson($url, $data)->assertUnprocessable();
        $this->postJson($additionalUrl, $additional)->assertUnprocessable()->assertJsonValidationErrors('receipt');
    }

    public function test_http_receipts_reject_nested_ids_outside_their_parents_and_retire_legacy_writes(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $other = Association::findOrFail(DB::table('memberships')->where('user_id', $this->otherSecretary->id)->value('association_id'));
        $foreign = app(ApprovalImport::class)->import($this->admin, $other, $this->commodity, $this->pdf('foreign'), $this->review());
        $foreignInput = $this->input($foreign);
        $this->denies(fn () => app(InputReceipts::class)->record($this->fo, $foreign, $foreignInput, $this->today, 1, 'pieces', 'Synthetic', 'Secretary unavailable'), 'occupied');
        $foreignReceipt = app(InputReceipts::class)->record($this->otherSecretary, $foreign, $foreignInput, $this->today, 1, 'pieces', 'Synthetic');
        $url = $this->receiptUrl($project, $input);
        $this->actingAs($this->admin)->getJson($this->receiptUrl($project, $foreignInput))->assertNotFound();
        $this->postJson($this->receiptUrl($project, $foreignInput), $this->receiptPayload())->assertNotFound();
        $this->postJson("$url/{$foreignReceipt->id}/corrections", $this->receiptPayload())->assertNotFound();

        $legacy = Str::uuid()->toString();
        $batchUrl = "/projects/{$project->id}/inputs/batches";
        $this->postJson($batchUrl)->assertGone();
        $this->postJson("$batchUrl/$legacy/receipts")->assertGone();
        $this->patchJson("$batchUrl/$legacy/receipts/$legacy")->assertGone();
        $this->patchJson("$batchUrl/$legacy")->assertGone();
        $deliveries = "/field-officer/projects/{$project->id}/deliveries";
        $this->actingAs($this->fo)->postJson($deliveries)->assertGone();
        $this->putJson("$deliveries/$legacy")->assertGone();
        $this->patchJson("$deliveries/$legacy/deferral")->assertGone();
        $this->postJson("$deliveries/$legacy/receipts")->assertGone();
        $this->patchJson("$deliveries/$legacy/receipts/$legacy")->assertGone();
        $this->actingAs($this->secretary)->postJson("/member/projects/{$project->id}/deliveries/$legacy/receipts")->assertGone();
    }

    public function test_http_partial_deliveries_replay_and_identical_distinct_operations_append(): void
    {
        $this->requireReceiptOperationSchema();
        $project = $this->approve();
        $input = $this->input($project);
        $url = $this->receiptUrl($project, $input);
        $data = $this->receiptPayload();
        $this->actingAs($this->secretary);
        $id = $this->postJson($url, $data)->assertCreated()->assertJsonPath('input_id', $input->id)->json('id');
        $this->postJson($url, ['quantity' => '40.000', 'unit' => 'Pieces'] + $data)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson($url, ['quantity' => '41'] + $data)->assertUnprocessable()->assertJsonValidationErrors('receipt');
        $second = $this->postJson($url, ['operation_key' => Str::uuid()->toString()] + $data)->assertCreated()->json('id');
        self::assertNotSame($id, $second);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('balance.received', '80.000')
            ->assertJsonPath('balance.receipt_status', 'partially_received')->assertJsonPath('balance.saad_accomplishment_percent', '1.60');
        self::assertSame(2, ProjectAuditLog::query()->where('project_id', $project->id)->where('action', 'receipt_recorded')->count());
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
    }

    public function test_http_receipt_fallback_keeps_real_authorship_and_rechecks_authority_on_retry(): void
    {
        $this->requireReceiptOperationSchema();
        $project = $this->approve();
        $url = $this->receiptUrl($project, $this->input($project));
        $data = ['fallback_reason' => 'Secretary unavailable'] + $this->receiptPayload();
        $this->actingAs($this->fo);
        $this->postJson($url, $data)->assertUnprocessable();
        $this->vacateTestOffice('secretary');
        $officerReceipt = $this->postJson($url, $data)->assertCreated()->json('id');
        $this->postJson($url, $data)->assertCreated()->assertJsonPath('id', $officerReceipt);
        $this->actingAs($this->admin);
        $adminReceipt = $this->postJson($url, ['fo_unavailable_reason' => 'Assigned FO unavailable'] + $data)->assertCreated()->json('id');
        self::assertSame($this->fo->id, ProjectInputReceipt::findOrFail($officerReceipt)->recorded_by);
        $receipt = ProjectInputReceipt::findOrFail($adminReceipt);
        self::assertSame($this->admin->id, $receipt->recorded_by);
        self::assertSame('secretary', $receipt->covered_role->value);
        self::assertStringContainsString('Assigned FO unavailable', $receipt->fallback_reason);

        $current = DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on');
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        $assignment = (array) $current->sole();
        $current->delete();
        $this->actingAs($this->fo)->postJson($url, $data)->assertNotFound();
        $gapReceipt = $this->actingAs($this->admin)->postJson($url, ['operation_key' => Str::uuid()->toString()] + $data)
            ->assertCreated()->json('id');
        $receipt = ProjectInputReceipt::findOrFail($gapReceipt);
        self::assertSame($this->admin->id, $receipt->recorded_by);
        self::assertSame('secretary', $receipt->covered_role->value);
        self::assertSame('Secretary unavailable', $receipt->fallback_reason);
        DB::table('field_assignments')->insert($assignment);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_http_correction_appends_and_replays_but_rejects_replacing_twice_or_correcting_used_stock(): void
    {
        $this->requireReceiptOperationSchema();
        [$project, $input, $unit, $treasurer] = $this->production();
        $service = app(InputReceipts::class);
        $first = $service->record($this->secretary, $project, $input, $this->today, 20, 'pieces', 'Synthetic');
        $url = $this->receiptUrl($project, $input);
        $correction = "$url/{$first->id}/corrections";
        $data = ['reason' => 'Wrong quantity'] + $this->receiptPayload();
        $this->actingAs($this->admin);
        $id = $this->postJson($correction, $data)->assertCreated()->json('id');
        $this->postJson($correction, $data)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson($correction, ['reason' => 'Changed reason'] + $data)->assertUnprocessable();
        $this->postJson($correction, ['operation_key' => Str::uuid()->toString()] + $data)->assertUnprocessable();
        $this->getJson($url)->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('balance.received', '140.000')
            ->assertJsonFragment(['replaces_receipt_id' => $first->id, 'id' => $id]);
        $history = collect($this->getJson($url.'?workspace=1')->assertOk()->json('data'))->keyBy('id');
        self::assertFalse($history[$first->id]['can_correct']);
        self::assertSame($id, $history[$first->id]['replacement_id']);
        self::assertTrue($history[$id]['can_correct']);
        self::assertSame('20.000', $first->refresh()->quantity);

        app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 10, 'Synthetic');
        $this->postJson("$url/$id/corrections", ['operation_key' => Str::uuid()->toString()] + $data)
            ->assertUnprocessable()->assertJsonValidationErrors('receipt');
        $history = collect($this->getJson($url.'?workspace=1')->assertOk()->json('data'))->keyBy('id');
        self::assertFalse($history[$id]['can_correct']);
        self::assertStringContainsString('may have been used', $history[$id]['correction_lock']);
    }

    public function test_http_additional_input_and_receipt_roll_back_with_audit_failure_and_retry_once(): void
    {
        $this->requireReceiptOperationSchema();
        $project = $this->approve();
        $failAudit = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $log) use (&$failAudit): void {
            if ($failAudit && $log->action === 'receipt_recorded') {
                $log->actor_id = Str::uuid()->toString();
            }
        });
        config(['app.debug' => false]);
        $url = "/projects/{$project->id}/inputs/additional";
        $data = ['item' => 'Synthetic feed', 'category' => 'feed', 'unit' => 'bags', 'funding_source' => 'saad'] + $this->receiptPayload();
        $this->actingAs($this->secretary)->postJson($url, $data)->assertInternalServerError();
        self::assertSame(1, ProjectInput::query()->where('project_id', $project->id)->count());
        self::assertSame(0, DB::table('project_receipt_operations')->where('project_id', $project->id)->count());
        self::assertSame(0, ProjectAuditLog::query()->where('project_id', $project->id)->whereIn('action', ['additional_input_recorded', 'receipt_recorded'])->count());

        $failAudit = false;
        $result = $this->postJson($url, $data)->assertCreated()->json();
        $this->postJson($url, $data)->assertCreated()->assertExactJson($result);
        $this->postJson($url, ['item' => 'Different feed'] + $data)->assertUnprocessable();
        self::assertSame(1, DB::table('project_receipt_operations')->where('project_id', $project->id)->count());
        self::assertSame(1, ProjectInputReceipt::query()->where('input_id', $result['input_id'])->count());
        $this->getJson("/projects/{$project->id}/inputs")
            ->assertJsonPath('data.1.funding_source', 'association')
            ->assertJsonPath('data.1.balance.saad_accomplishment_percent', null);
    }

    private function requireReceiptOperationSchema(): void
    {
        if (! Schema::hasTable('project_receipt_operations')) {
            self::markTestSkipped('Requires the reviewed receipt operation migration on the disposable database.');
        }
    }

    private function receiptUrl(Project $project, ProjectInput $input): string
    {
        return "/projects/{$project->id}/inputs/{$input->id}/receipts";
    }

    private function receiptPayload(): array
    {
        return [
            'operation_key' => Str::uuid()->toString(),
            'received_on' => $this->today,
            'quantity' => '40',
            'unit' => 'pieces',
            'receiver_name' => 'Synthetic receiver',
        ];
    }
}
