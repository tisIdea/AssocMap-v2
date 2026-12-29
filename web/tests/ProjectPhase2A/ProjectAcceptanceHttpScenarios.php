<?php

namespace Tests\ProjectPhase2A;

use App\Models\AccountRole;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectHarvest;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectStatus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

trait ProjectAcceptanceHttpScenarios
{
    public function test_phase4a_approved_project_runs_through_http_to_bfar_completion(): void
    {
        Mail::fake();
        Notification::fake();
        $project = $this->confirmProjectAndSupplement();
        $input = $project->inputs()->where('approved_quantity', 100)->sole();
        $base = "/projects/{$project->id}";
        $receipts = $this->receiptUrl($project, $input);

        $delivery = ['unit' => $input->unit];
        $fallback = ['fallback_reason' => 'Secretary unavailable'] + $delivery + $this->receiptPayload();
        $reappoint = $this->vacateTestOffice('secretary');
        $receipt = $this->actingAs($this->fo)->postJson($receipts, ['received_on' => $this->yesterday] + $fallback)
            ->assertCreated()->json('id');
        $reappoint();
        $second = $this->actingAs($this->secretary)->postJson($receipts, $delivery + $this->receiptPayload())->assertCreated()->json('id');
        $this->getJson($receipts)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('balance.received', '80.000')
            ->assertJsonFragment(['id' => $receipt, 'received_on' => $this->yesterday])
            ->assertJsonFragment(['id' => $second, 'received_on' => $this->today]);
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);

        $unit = $this->installAndInspectCage($project, $this->cageMeasurements());
        $production = $this->productionUrl($project);
        $treasurerFallback = ['fallback_reason' => 'Treasurer unavailable'];
        $this->getJson("$production/stockable-inputs")->assertOk()
            ->assertJsonPath('data.0.id', $input->id)->assertJsonPath('data.0.available', '80.000');
        $cycleId = $this->postJson("$production/units/$unit/stocking", $this->stockPayload($input, 70) + $treasurerFallback)
            ->assertCreated()->json('id');
        $cycle = ProjectProductionCycle::findOrFail($cycleId);
        $cycleUrl = $this->harvestCycleUrl($project, $cycle);
        $this->getJson("$production/stockable-inputs")->assertOk()->assertJsonPath('data.0.available', '10.000');
        $this->getJson("$production/ready-units")->assertOk()->assertJsonCount(0, 'data');
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        $this->actingAs($this->admin)->postJson("$base/status/complete", $this->completionPayload($project))->assertUnprocessable();
        $this->postJson("$receipts/$receipt/corrections", ['reason' => 'Retest used stock'] + $delivery + $this->receiptPayload())
            ->assertUnprocessable()->assertJsonValidationErrors('receipt');

        $partial = $this->actingAs($this->fo)->postJson("$cycleUrl/harvests", $this->harvestPayload('partial', '40') + $treasurerFallback)
            ->assertCreated()->json('id');
        $this->getJson("$cycleUrl/performance")->assertOk()->assertJsonPath('total_kg', '40.000');
        $funding = $this->submitAcceptanceFinances($project, $cycle, $partial, $treasurerFallback);
        $this->getJson("$cycleUrl/finance")->assertOk()->assertJsonPath('gross', '3000.00');
        $this->postJson("$base/finance/sales/{$funding['sales']}/review", $this->reviewPayload($funding['sales']))->assertUnprocessable();
        $this->postJson("$cycleUrl/harvests", $this->harvestPayload('final', '30') + $treasurerFallback)->assertCreated();
        $this->getJson("$cycleUrl/performance")->assertOk()->assertJsonPath('total_kg', '70.000');

        $issue = $this->resolveAcceptanceIssue($base, $project);
        $this->actingAs($this->admin)->postJson("$base/status/resume", $this->statusPayload($project, 'Repairs confirmed', true))->assertNoContent();
        foreach (['sales', 'expenses'] as $type) {
            $id = $funding[$type];
            $this->postJson("$base/finance/$type/$id/review", $this->reviewPayload($id))->assertForbidden();
        }
        $this->assertDatabaseHas('project_harvest_uses', ['id' => $funding['uses'], 'status' => 'verified']);
        $this->getJson("$cycleUrl/finance")->assertOk()->assertJsonPath('gross', '3000.00');
        $this->postJson("$base/status/complete", $this->completionPayload($project))->assertNoContent();
        self::assertSame(ProjectStatus::Completed, $project->refresh()->workflow_status);

        $history = collect($this->getJson("$base/status/audit")->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->json('data'));
        foreach ([
            ['receipt_recorded', $receipt, $this->fo->id, AccountRole::FieldOfficer, 'Secretary unavailable', $this->yesterday],
            ['cycle_started', $cycleId, $this->fo->id, AccountRole::FieldOfficer, 'Treasurer unavailable', $this->today],
            ['harvest_recorded', $partial, $this->fo->id, AccountRole::FieldOfficer, 'Treasurer unavailable', $this->today],
            ['project_complete', $project->id, $this->admin->id, AccountRole::Admin, 'BFAR confirmed graduation', $this->today],
        ] as [$action, $record, $actor, $role, $reason, $on]) {
            $entry = $history->where('action', $action)->where('record_id', $record)->sole();
            self::assertSame($actor, $entry['actor_id']);
            self::assertSame($role->value, $entry['actor_role']);
            self::assertSame($reason, $entry['reason']);
            self::assertSame($on, substr($entry['effective_on'], 0, 10));
            self::assertNotEmpty($entry['submitted_at']);
        }
        $this->actingAs($this->fo)->getJson("$base/status/audit")->assertForbidden();
        $this->getJson("$cycleUrl/performance")->assertOk()->assertJsonPath('total_kg', '70.000');
        $this->actingAs($this->secretary)->getJson("$base/issues/$issue")->assertOk()->assertJsonPath('status', 'resolved');
        $this->getJson($receipts)->assertOk()->assertJsonCount(2, 'data');
        $this->postJson($receipts, $delivery + $this->receiptPayload())->assertUnprocessable();
    }

    private function confirmProjectAndSupplement(): Project
    {
        Commodity::query()->firstOrCreate(['name' => 'Milkfish']);
        Process::fake()->preventStrayProcesses();
        config(['project-workflow.approval_extraction.jar' => null]);
        $this->actingAs($this->admin);
        $first = $this->approvalConfirmationUrl('original');
        $payload = [
            'bfar_approved' => true, 'reviewed' => true, 'project_name' => 'Synthetic HTTP acceptance project',
            'commodity' => 'Milkfish', 'production_system' => 'Cage culture', 'program_year' => (int) substr($this->yesterday, 0, 4),
            'issue_date' => $this->yesterday, 'review_note' => 'Verified the signed approval.',
            'target_units' => 1, 'project_duration' => '6 months',
            'lines' => [[
                'item' => 'Milkfish fingerlings', 'unit' => 'pcs', 'category' => 'stocking_material',
                'quantity' => 100, 'source_reference' => 'Signed page 2', 'review_note' => 'Confirmed approved quantity.',
            ]],
        ];
        $project = Project::findOrFail($this->postJson($first, $payload)->assertCreated()->json('id'));

        $supplement = $this->approvalConfirmationUrl('supplement');
        $payload['lines'][0]['quantity'] = 50;
        $this->postJson($supplement, ['bfar_approved' => false] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('bfar_approved');
        $this->postJson($supplement, $payload)->assertCreated()->assertJsonPath('id', $project->id);
        $this->postJson($this->approvalConfirmationUrl('supplement'), $payload)->assertUnprocessable();
        self::assertSame(2, $project->inputs()->count());

        return $project;
    }

    private function approvalConfirmationUrl(string $source): string
    {
        $id = $this->postJson('/projects/approval-reviews', [
            'association_id' => $this->association->id, 'approval_pdf' => $this->pdf($source),
        ])->assertAccepted()->json('id');

        return "/projects/approval-reviews/$id/associations/{$this->association->id}/confirm";
    }

    private function installAndInspectCage(Project $project, array $measurements = []): string
    {
        $sites = $this->siteUrl($project);
        $site = $this->actingAs($this->fo)->postJson($sites, [
            'name' => 'Synthetic acceptance site', 'barangay_id' => $this->barangay->id, 'longitude' => 123.95, 'latitude' => 10.3,
            'operation_key' => (string) Str::uuid(),
        ])->assertCreated()->json('id');
        $this->actingAs($this->secretary);
        $this->postJson("$sites/$site/installations/start", ['event_on' => $this->yesterday])->assertCreated();
        $this->postJson("$sites/$site/installations/complete", ['event_on' => $this->today])->assertCreated();
        $unit = $this->actingAs($this->fo)->postJson("$sites/$site/units", ['label' => 'Acceptance cage', 'unit_type' => 'Cage'])
            ->assertCreated()->json('id');
        $this->postJson("$sites/$site/units/$unit/inspections", [
            'inspected_on' => $this->today, ...$measurements, 'findings' => 'Ready for stocking', 'operation_key' => (string) Str::uuid(),
        ])->assertCreated();

        return $unit;
    }

    private function submitAcceptanceFinances(Project $project, ProjectProductionCycle $cycle, string $partial, array $fallback): array
    {
        $harvest = $this->financeHarvestUrl($project, ProjectHarvest::findOrFail($partial));
        $finance = $this->financeUrl($project);

        return [
            'sales' => $this->postJson("$harvest/sales", $this->salePayload('30') + $fallback)->assertCreated()->json('id'),
            'uses' => $this->postJson("$harvest/uses", $this->usePayload('10') + $fallback)->assertCreated()->json('id'),
            'expenses' => $this->postJson("$finance/expenses", $this->expensePayload('20') + ['cycle_id' => $cycle->id] + $fallback)
                ->assertCreated()->json('id'),
        ];
    }

    private function resolveAcceptanceIssue(string $base, Project $project): string
    {
        $issue = $this->actingAs($this->secretary)->postJson("$base/issues", $this->issuePayload())->assertCreated()->json('id');
        $this->actingAs($this->admin)->postJson("$base/status/suspend", $this->statusPayload($project))->assertNoContent();
        $this->actingAs($this->fo)->postJson("$base/issues/$issue/assessment", [
            'operation_key' => (string) Str::uuid(), 'severity' => 'low', 'corrective_action' => 'Check records', 'follow_up' => 'Confirm resolution',
        ])->assertNoContent();
        $this->postJson("$base/issues/$issue/resolution", [
            'operation_key' => (string) Str::uuid(), 'resolved_on' => $this->today, 'resolution' => 'Records reviewed',
        ])->assertNoContent();

        return $issue;
    }
}
