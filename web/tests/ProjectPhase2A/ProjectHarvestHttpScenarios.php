<?php

namespace Tests\ProjectPhase2A;

use App\Models\Association;
use App\Models\Commodity;
use App\Models\HarvestUsePurpose;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvest;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectStatus;
use App\Models\ProjectUnitStatus;
use App\Models\User;
use App\Services\Project\ApprovalImport;
use App\Services\Project\Finances;
use App\Services\Project\Issues;
use App\Services\Project\ProductionCycles;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Sites;
use App\Services\Project\Stocking;
use App\Services\Project\Units;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait ProjectHarvestHttpScenarios
{
    public function test_growing_harvest_workspace_uses_adjusted_forecast_without_replacing_missing_baseline(): void
    {
        $this->withoutVite();
        [$project, , $unit] = $this->production();
        $cycle = app(Stocking::class)->register($this->fo, $project, $unit, $this->yesterday, 1000, 'Previously stocked', ProjectFundingSource::Saad);
        $url = $this->harvestCycleUrl($project, $cycle);
        $page = route('field-officer.projects.show', ['project' => $project, 'tab' => 'production', 'cycle' => $cycle->id]);

        $this->actingAs($this->fo)->get($page)->assertOk()->assertSee('"currentForecastKg":null');
        $this->patchJson("$url/forecast", [
            'operation_key' => (string) Str::uuid(), 'reason' => 'Field observation',
            'survival_fraction' => '0.8', 'expected_kg_each' => '0.4', 'culture_duration_days' => 120,
        ])->assertNoContent();

        $this->get($page)->assertOk()->assertSee('320 kg')->assertSee('"currentForecastKg":"320.000"');
        $this->getJson("$url/performance?workspace=1")->assertOk()->assertJsonPath('baseline_kg', null);
        self::assertNull($cycle->refresh()->expected_kg);
    }

    public function test_harvest_workspace_projects_full_totals_and_keeps_detail_and_audit_scoped(): void
    {
        $this->withoutVite();
        [$project, $input, $unit, $treasurer] = $this->production();
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->yesterday, 30, 'Stocked');
        $url = $this->harvestCycleUrl($project, $cycle);
        $workspace = ['project' => $project, 'tab' => 'production', 'cycle' => $cycle->id];
        $member = route('member.projects.show', $workspace);
        $production = route('member.projects.show', ['project' => $project, 'tab' => 'production']);
        $this->actingAs($treasurer);
        $last = null;
        foreach (range(1, 26) as $entry) {
            $last = $this->postJson("$url/harvests", $this->harvestPayload('partial', '1.125'))->assertCreated()->json('id');
        }
        ProjectHarvest::findOrFail($last)->forceFill([
            'voided_by' => $this->admin->id, 'voided_at' => now(), 'void_reason' => 'Synthetic historical void',
        ])->save();
        $this->getJson("$url/harvests")->assertOk()->assertJsonCount(25, 'data');
        $this->getJson("$url/harvests?page=2")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("$url/performance")->assertOk()->assertJsonMissingPath('partial_count');
        $this->getJson("$url/performance?workspace=1")->assertOk()
            ->assertJsonPath('total_kg', '28.125')->assertJsonPath('partial_count', 25)
            ->assertJsonPath('latest_partial_on', $this->today)->assertJsonPath('performance', null)
            ->assertJsonPath('expected_harvest_on', null);
        $this->getJson("$url/harvests/$last?workspace=1")->assertOk()
            ->assertJsonMissingPath('recorded_by')->assertJsonMissingPath('fallback_reason')->assertJsonMissingPath('correction_block');
        $this->get($member.'&harvest_view=history')->assertOk()->assertSee('Chronological Harvest Records')->assertSee('Record Harvest');
        $history = $this->get($production.'&production_view=harvests&harvest_kind=partial&page=2')->assertOk()->viewData('records');
        self::assertSame(25, $history['harvestHistory']->total());
        self::assertSame('28.125', $history['totals']->first());

        $this->actingAs($this->secretary)->get($member.'&harvest_view=performance')->assertOk()->assertSee('Harvest Schedule and Performance')
            ->assertSee('Report Production Loss')->assertDontSee('Chronological Harvest Records');
        $this->get($member.'&harvest_view=history')->assertOk()->assertSee('Chronological Harvest Records')
            ->assertDontSee('Record Harvest')->assertDontSee('Record sale')->assertDontSee('Record use');
        $this->get($production.'&production_view=harvests')->assertOk()
            ->assertSee('View Harvest Details')->assertDontSee('Record Harvest');
        $this->getJson("$url/performance?workspace=1")->assertOk()->assertJsonPath('total_kg', '28.125')->assertJsonPath('latest_partial_on', $this->today);
        $this->getJson("$url/harvests/$last?workspace=1")->assertOk()->assertJsonMissingPath('void_reason')
            ->assertJsonMissingPath('recorded_by')->assertJsonPath('finance', null);
        $this->postJson("$url/production-loss", [
            'operation_key' => (string) Str::uuid(), 'title' => 'Synthetic production loss',
            'incident_on' => $this->today, 'description' => 'Synthetic loss following partial harvest.',
        ])->assertCreated();
        $this->get($member.'&harvest_view=harvests')->assertOk()
            ->assertSee('The cycle remains open')->assertDontSee('Report Production Loss')->assertDontSee('Record Zero Final Harvest');
        $this->actingAs($treasurer)->get($member.'&harvest_view=harvests')->assertOk()->assertSee('Pending Loss Verification')->assertDontSee('Record Zero Final Harvest');
        $this->actingAs($this->otherSecretary)->get($member.'&harvest_view=performance')->assertNotFound();
        $this->actingAs($this->admin)->getJson("$url/harvests/$last?workspace=1")->assertOk()
            ->assertJsonPath('recorded_by', $treasurer->id)->assertJsonPath('correction_block', 'This harvest was voided.')
            ->assertJsonPath('void_reason', 'Synthetic historical void');
        $this->getJson("$url/harvests/$last")->assertOk()->assertJsonMissingPath('correction_block')->assertJsonMissingPath('recorder_name');
        $reason = ['operation_key' => (string) Str::uuid(), 'reason' => 'Synthetic blocked stocking edit'];
        $this->postJson("$url/stocking/corrections", $reason + ['stocked_count' => 25])->assertUnprocessable();
        $this->postJson("$url/stocking/void", $reason)->assertUnprocessable();
    }

    public function test_harvest_http_enforces_current_authority_fallback_and_read_projection(): void
    {
        [$project, $input, $unit, $treasurer] = $this->production();
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 30, 'Stocked');
        $url = $this->harvestCycleUrl($project, $cycle);
        $payload = $this->harvestPayload('partial', '3.125');
        $this->getJson("$url/harvests")->assertUnauthorized();
        $this->postJson("$url/harvests", $payload)->assertUnauthorized();
        $this->actingAs($this->otherSecretary)->getJson("$url/performance")->assertNotFound();
        $this->actingAs($this->formerFo)->getJson("$url/harvests")->assertNotFound();
        $this->actingAs($this->secretary)->getJson("$url/harvests")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("$url/performance")->assertOk()->assertJsonPath('total_kg', '0.000');
        $this->postJson("$url/harvests", $payload)->assertForbidden();

        $expired = User::factory()->create();
        $this->assignOfficer($this->association, $expired, $this->yesterday, $this->today, 'treasurer');
        $this->actingAs($expired)->postJson("$url/harvests", $payload)->assertForbidden();
        $this->getJson("$url/harvests")->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($treasurer)->postJson("$url/harvests", $payload + ['fallback_reason' => 'Cannot cover own role'])->assertUnprocessable();
        $first = $this->postJson("$url/harvests", $payload)->assertCreated()->json('id');
        $this->postJson("$url/harvests", $payload)->assertCreated()->assertJsonPath('id', $first);
        $second = $this->postJson("$url/harvests", $this->harvestPayload('partial', '3.125'))->assertCreated()->json('id');
        self::assertNotSame($first, $second);

        $this->actingAs($this->fo)->postJson("$url/harvests", $payload)->assertUnprocessable();
        $this->postJson("$url/harvests", $payload + ['fallback_reason' => 'Away', 'fo_unavailable_reason' => 'Away'])->assertUnprocessable();
        $fallback = $payload + ['fallback_reason' => 'Treasurer unavailable'];
        $reappoint = $this->vacateTestOffice('treasurer');
        $third = $this->postJson("$url/harvests", $fallback)->assertCreated()->json('id');
        $reappoint();
        $this->getJson("$url/harvests/$third")->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('quantity', '3.125')->assertJsonMissingPath('recorded_by')->assertJsonMissingPath('fallback_reason');
        $this->actingAs($this->admin)->postJson("$url/harvests", $fallback)->assertUnprocessable();
        $this->postJson("$url/harvests", $fallback + ['fo_unavailable_reason' => 'Officer on leave'])->assertCreated();
        $this->getJson("$url/harvests/$third")->assertOk()->assertJsonPath('recorded_by', $this->fo->id)
            ->assertJsonPath('covered_role', 'treasurer')->assertJsonPath('fallback_reason', 'Treasurer unavailable');
        self::assertSame($this->fo->id, $this->harvestAudit($third, 'harvest_recorded')->actor_id);

        $assignment = DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on');
        $coverage = (array) $assignment->sole();
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        $assignment->delete();
        $gap = $this->harvestPayload('partial', '1') + ['fallback_reason' => 'Treasurer unavailable'];
        $this->postJson("$url/harvests", $gap + ['fo_unavailable_reason' => 'No assigned officer'])->assertUnprocessable();
        $this->postJson("$url/harvests", $gap)->assertCreated();
        DB::table('field_assignments')->insert($coverage);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $assignment->update(['field_officer_id' => $this->formerFo->id]);
        $this->actingAs($this->fo)->postJson("$url/harvests", $fallback)->assertNotFound();
        $this->getJson("$url/harvests/$third")->assertNotFound();
        $this->actingAs($treasurer)->getJson("$url/harvests")->assertOk()->assertJsonCount(5, 'data');
    }

    public function test_harvest_http_final_preserves_forecast_and_releases_only_its_unit(): void
    {
        [$project, $input, $unit, $treasurer, $second] = $this->production();
        $forecasts = app(ProductionCycles::class);
        $forecasts->defaults($this->admin, $project, '1', '1', 1);
        $stocking = app(Stocking::class);
        $cycle = $stocking->record($treasurer, $project, $unit, $input, $this->yesterday, 70, 'Stocked');
        $forecasts->adjust($this->fo, $project, $cycle, 'Field observation', '0.8');
        $other = $stocking->record($treasurer, $project, $second, $input, $this->yesterday, 20, 'Second unit');
        $url = $this->harvestCycleUrl($project, $cycle);
        $payload = $this->harvestPayload('partial', '40');
        $final = $this->harvestPayload('final', '30');
        $this->actingAs($treasurer);
        foreach ([
            ['quantity' => '0'], ['quantity' => '-1'], ['quantity' => '1.0001'], ['harvest_date' => $this->future()],
            ['harvest_date' => now('Asia/Manila')->subDays(2)->toDateString()], ['weight_basis' => 'dry'],
        ] as $invalid) {
            $this->postJson("$url/harvests", $invalid + $payload)->assertUnprocessable();
        }
        $this->postJson("$url/harvests", $payload + ['cycle_id' => $other->id, 'total_kg' => '900', 'recorded_by' => $this->admin->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['cycle_id', 'total_kg', 'recorded_by']);
        $partial = $this->postJson("$url/harvests", $payload)->assertCreated()->json('id');
        // Existing void markers remain visible in history and excluded from yield.
        $voided = $cycle->harvests()->make();
        $voided->forceFill([
            'project_id' => $project->id, 'recorded_by' => $treasurer->id, 'kind' => 'partial', 'quantity' => '15.500',
            'harvest_date' => $this->today, 'voided_at' => now(), 'voided_by' => $this->admin->id, 'void_reason' => 'Historical fixture',
        ])->save();
        $this->getJson("$url/harvests/{$voided->id}")->assertOk()->assertJsonPath('quantity', '15.500');
        $this->getJson("$url/performance")->assertOk()->assertJsonPath('total_kg', '40.000')
            ->assertJsonPath('performance', null)->assertJsonPath('variance_kg', null);
        $this->postJson("$url/harvests", ['harvest_date' => $this->yesterday] + $final)->assertUnprocessable();
        $id = $this->postJson("$url/harvests", $final)->assertCreated()->json('id');
        $this->postJson("$url/harvests", $final)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson("$url/harvests", $payload)->assertCreated()->assertJsonPath('id', $partial);
        $this->postJson("$url/harvests", ['quantity' => '31'] + $final)->assertUnprocessable();
        $this->postJson("$url/harvests", $this->harvestPayload('final', '30'))->assertUnprocessable();
        $this->postJson("$url/harvests", $this->harvestPayload('partial', '10'))->assertUnprocessable();
        $this->getJson("$url/performance")->assertOk()->assertJsonPath('total_kg', '70.000')
            ->assertJsonPath('status', 'completed')->assertJsonPath('expected_kg', '70.000')
            ->assertJsonPath('variance_kg', '0.000')->assertJsonPath('achievement_percent', '100.00')
            ->assertJsonPath('performance', 'Met Estimate')->assertJsonPath('timing', 'On Time')
            ->assertJsonPath('final_harvest_date', $this->today)->assertJsonPath('completed_cycles', 1);
        self::assertSame('0.800000', $cycle->refresh()->adjusted_survival_fraction);
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        self::assertSame(ProductionCycleStatus::Growing, $other->refresh()->status);
        self::assertSame(2, $cycle->harvests()->whereNull('voided_at')->count());
        self::assertSame($final['operation_key'], $this->harvestAudit($id, 'harvest_recorded')->new_values['operation_key']);
        $base = $this->productionUrl($project);
        $this->getJson("$base/ready-units")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $unit->id);
        $this->postJson("$base/units/{$unit->id}/stocking", $this->stockPayload($input))->assertCreated();
    }

    public function test_harvest_http_documents_mixed_and_total_loss_on_damaged_suspended_projects(): void
    {
        [$project, $input, $unit, $treasurer, $second, $site] = $this->production();
        $stock = app(Stocking::class);
        $mixed = $stock->record($treasurer, $project, $unit, $input, $this->today, 20, 'Mixed');
        app(ProductionCycles::class)->defaults($this->admin, $project, '1', '1', 1);
        $lost = $stock->record($treasurer, $project, $second, $input, $this->yesterday, 20, 'Lost');
        $mixedUrl = $this->harvestCycleUrl($project, $mixed);
        $lostUrl = $this->harvestCycleUrl($project, $lost);
        $issues = app(Issues::class);
        $storm = $issues->report($this->secretary, $project, 'site', 'Storm damage', $this->today, 'Nets damaged', ['site_id' => $site, 'cycle_id' => $mixed]);
        $damage = app(Sites::class)->flagDamage($this->fo, $project, $site, $storm, $this->today, 'Storm damage');
        app(Units::class)->retire($this->fo, $project, $site, $second, $this->today, 'Retired after damage');
        app(ProjectStatusTransitions::class)->suspend($this->admin, $project, 'Storm review', $this->today);
        $inspectionCount = DB::table('project_unit_inspections')->whereIn('unit_id', [$unit->id, $second->id])->count();

        $final = $this->harvestPayload('final', '0');
        $report = ['incident_on' => $this->today, 'title' => 'Production loss', 'description' => 'Storm destroyed the remaining stock'];
        $this->actingAs($treasurer)->postJson("$mixedUrl/harvests", $final)->assertUnprocessable();
        $this->postJson("$mixedUrl/harvests", $final + ['loss_issue_id' => $storm->id])->assertUnprocessable();
        $this->getJson("$mixedUrl/production-loss")->assertOk()->assertExactJson(['data' => null]);
        self::assertSame(1, $project->issues()->count());
        $this->actingAs($this->otherSecretary)->postJson("$mixedUrl/production-loss", $report)->assertNotFound();
        $this->actingAs($this->secretary)->postJson("$mixedUrl/production-loss", ['incident_on' => $this->yesterday] + $report)->assertUnprocessable();
        $this->postJson("$mixedUrl/production-loss", ['incident_on' => $this->future()] + $report)->assertUnprocessable();
        $partialLoss = $this->postJson("$mixedUrl/production-loss", $report)->assertCreated()->json('id');
        $this->postJson("$mixedUrl/production-loss", $report)->assertUnprocessable();
        $totalLoss = $this->postJson("$lostUrl/production-loss", $report)->assertCreated()->json('id');
        self::assertSame($this->secretary->id, $project->issues()->findOrFail($partialLoss)->recorded_by);
        $this->actingAs($treasurer)->getJson("$mixedUrl/production-loss")->assertOk()
            ->assertExactJson(['data' => ['id' => $partialLoss, 'incident_on' => $this->today]]);
        $this->postJson("$mixedUrl/harvests", $final + ['loss_issue_id' => $totalLoss])->assertUnprocessable();
        $this->postJson("$lostUrl/harvests", array_replace($final, [
            'harvest_date' => $this->yesterday, 'loss_issue_id' => $totalLoss,
        ]))->assertUnprocessable();
        $this->postJson("$mixedUrl/harvests", $this->harvestPayload('partial', '0') + ['loss_issue_id' => $partialLoss])->assertUnprocessable();
        $this->postJson("$mixedUrl/harvests", $this->harvestPayload('partial', '40') + ['loss_issue_id' => $partialLoss])->assertUnprocessable();
        $this->postJson("$mixedUrl/harvests", $this->harvestPayload('partial', '40'))->assertCreated();

        $this->postJson("$mixedUrl/harvests", $final + ['loss_issue_id' => $partialLoss])->assertUnprocessable();
        $this->actingAs($this->fo)->postJson("$mixedUrl/production-loss/actions/confirm", $this->lossDecision($mixed, $partialLoss, '40'))->assertNoContent();
        $this->getJson("$mixedUrl/performance")->assertOk()->assertJsonPath('total_kg', '40.000')
            ->assertJsonPath('performance', null)->assertJsonPath('achievement_percent', null)
            ->assertJsonPath('status', 'completed')->assertJsonPath('completed_cycles', 1);
        $this->postJson("$lostUrl/production-loss/actions/confirm", $this->lossDecision($lost, $totalLoss, '0'))->assertNoContent();
        $this->getJson("$lostUrl/performance")->assertOk()->assertJsonPath('total_kg', '0.000')
            ->assertJsonPath('status', 'lost')->assertJsonPath('performance', 'Total Production Loss')
            ->assertJsonPath('expected_harvest_on', $this->today)->assertJsonPath('variance_kg', '-20.000')
            ->assertJsonPath('achievement_percent', '0.00')->assertJsonPath('timing', null)->assertJsonPath('completed_cycles', 1);
        $this->withoutVite()->actingAs($treasurer)->get(route('member.projects.show', ['project' => $project, 'tab' => 'production', 'cycle' => $lost->id]))
            ->assertOk()->assertSee('Production loss · Confirmed')->assertDontSee('data-production-open="harvest"', false);
        self::assertSame(0, $lost->harvests()->count());
        self::assertSame(1, $mixed->harvests()->count());
        self::assertSame($partialLoss, $mixed->refresh()->loss_issue_id);
        self::assertSame($totalLoss, $lost->refresh()->loss_issue_id);
        self::assertNull($damage->refresh()->cleared_at);
        self::assertSame(ProjectStatus::Suspended, $project->refresh()->workflow_status);
        self::assertSame(ProjectUnitStatus::Planned, $unit->refresh()->status);
        self::assertSame(ProjectUnitStatus::Inactive, $second->refresh()->status);
        self::assertSame($inspectionCount, DB::table('project_unit_inspections')->whereIn('unit_id', [$unit->id, $second->id])->count());
    }

    public function test_harvest_http_preserves_seaweed_basis_and_decimal_precision(): void
    {
        $this->withoutVite();
        $this->commodity = Commodity::query()->firstOrCreate(['name' => 'Seaweed']);
        [$project, , $unit, $treasurer, $second] = $this->production();
        $cycle = app(Stocking::class)->register($this->fo, $project, $unit, $this->today, 30, 'Existing seaweed', ProjectFundingSource::Saad);
        $url = $this->harvestCycleUrl($project, $cycle);
        $partial = $this->harvestPayload('partial', '40.123');
        $this->actingAs($treasurer)->postJson("$url/harvests", $partial)->assertUnprocessable();
        $this->postJson("$url/harvests", $partial + ['weight_basis' => 'fresh'])->assertCreated();
        $this->getJson("$url/performance")->assertOk()->assertJsonPath('weight_basis', 'fresh');
        $final = $this->harvestPayload('final', '30.456');
        $this->postJson("$url/harvests", $final + ['weight_basis' => 'dry'])->assertUnprocessable();
        $this->postJson("$url/harvests", $final + ['weight_basis' => 'fresh'])->assertCreated();
        $this->getJson("$url/performance")->assertOk()->assertJsonPath('total_kg', '70.579')
            ->assertJsonPath('weight_basis', 'fresh')->assertJsonPath('expected_kg', null)->assertJsonPath('timing', null);
        $dry = app(Stocking::class)->register($this->fo, $project, $second, $this->today, 30, 'Existing second seaweed unit', ProjectFundingSource::Saad);
        $this->postJson($this->harvestCycleUrl($project, $dry).'/harvests', $this->harvestPayload('partial', '6.125') + ['weight_basis' => 'dry'])
            ->assertCreated();
        $this->get(route('member.projects.show', ['project' => $project, 'tab' => 'production']))
            ->assertOk()->assertSee('70.579 kg · Fresh')->assertSee('6.125 kg · Dry')->assertDontSee('76.704 kg');
    }

    public function test_harvest_http_scopes_nested_cycles_harvests_and_losses(): void
    {
        [$project, $input, $unit, $treasurer, $second] = $this->production();
        $stocking = app(Stocking::class);
        $cycle = $stocking->record($treasurer, $project, $unit, $input, $this->today, 20, 'Stocked');
        $other = $stocking->record($treasurer, $project, $second, $input, $this->today, 20, 'Stocked');
        $foreign = app(ApprovalImport::class)->import($this->admin, Association::query()->visibleTo($this->otherSecretary)->sole(),
            $this->commodity, $this->pdf('foreign harvest'), $this->review());
        $site = $this->pin($foreign);
        app(Sites::class)->setReadiness($this->fo, $foreign, $site, true, 0, 'Site verified');
        $foreignUnit = app(Units::class)->create($this->fo, $foreign, $site, 'Foreign cage', 'Cage');
        app(Units::class)->inspect($this->fo, $foreign, $site, $foreignUnit, $this->today, 'Ready');
        $foreignCycle = $stocking->register($this->admin, $foreign, $foreignUnit, $this->today, 20, 'Stocked', ProjectFundingSource::Saad);
        $foreignIssue = app(Issues::class)->report($this->otherSecretary, $foreign, 'production_loss', 'Foreign loss', $this->today, 'Storm', ['cycle_id' => $foreignCycle]);

        $url = $this->harvestCycleUrl($project, $cycle);
        $partial = $this->harvestPayload('partial', '5');
        $id = $this->actingAs($treasurer)->postJson("$url/harvests", $partial)->assertCreated()->json('id');
        $this->postJson("$url/harvests", $this->harvestPayload('final', '0') + ['loss_issue_id' => $foreignIssue->id])->assertUnprocessable();
        $otherUrl = $this->harvestCycleUrl($project, $other);
        $this->getJson("$otherUrl/harvests/$id")->assertNotFound();
        $this->actingAs($this->admin)->postJson("$otherUrl/harvests/$id/corrections", $this->harvestCorrection('7'))->assertNotFound();
        $wrongCycle = $this->harvestCycleUrl($project, $foreignCycle);
        $this->getJson("$wrongCycle/performance")->assertNotFound();
        $this->postJson("$wrongCycle/harvests", $partial)->assertNotFound();
        $this->postJson("$wrongCycle/production-loss", [
            'title' => 'Out of scope', 'description' => 'Wrong project', 'incident_on' => $this->today,
        ])->assertNotFound();
        self::assertSame(1, $project->harvests()->count());
        self::assertSame(0, $project->issues()->count());
    }

    public function test_harvest_http_admin_corrections_preserve_authorship_and_block_dependents(): void
    {
        [$project, $input, $unit, $treasurer] = $this->production();
        $stock = app(Stocking::class);
        app(ProductionCycles::class)->defaults($this->admin, $project, '0.5', '1', 2);
        $cycle = $stock->record($treasurer, $project, $unit, $input, $this->yesterday, 60, 'Stocked');
        $url = $this->harvestCycleUrl($project, $cycle);
        $this->actingAs($treasurer);
        $harvests = [];
        foreach (range(1, 4) as $entry) {
            $id = $this->postJson("$url/harvests", $this->harvestPayload('partial', '10'))->assertCreated()->json('id');
            $harvests[] = ProjectHarvest::findOrFail($id);
        }
        [$editable, $sold, $used, $linked] = $harvests;
        $correction = "$url/harvests/{$editable->id}/corrections";
        $change = $this->harvestCorrection('20.125');
        $this->postJson($correction, $change)->assertForbidden();
        $this->actingAs($this->fo)->postJson($correction, $change)->assertForbidden();
        $this->actingAs($this->admin)->postJson($correction, ['reason' => '   '] + $change)->assertUnprocessable();
        $this->postJson($correction, ['harvest_date' => $this->future()] + $change)->assertUnprocessable();
        $this->postJson($correction, $change + ['recorded_by' => $this->admin->id, 'kind' => 'final'])->assertUnprocessable();
        $failAudit = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $audit) use (&$failAudit, $editable): void {
            if ($failAudit && $audit->record_id === $editable->id && $audit->action === 'harvest_corrected') {
                $audit->actor_id = null;
            }
        });
        $this->postJson($correction, $change)->assertInternalServerError();
        self::assertSame('10.000', $editable->refresh()->quantity);
        self::assertSame(0, ProjectAuditLog::where('record_id', $editable->id)->where('action', 'harvest_corrected')->count());
        $failAudit = false;
        $this->postJson($correction, $change)->assertNoContent();
        $this->postJson($correction, $change)->assertNoContent();
        $this->postJson($correction, ['quantity' => '21'] + $change)->assertUnprocessable();
        $audit = $this->harvestAudit($editable->id, 'harvest_corrected');
        self::assertSame($this->admin->id, $audit->actor_id);
        self::assertSame('Corrected scale reading', $audit->reason);
        self::assertSame('10.000', $audit->old_values['quantity']);
        self::assertSame('20.125', $audit->new_values['quantity']);
        self::assertSame($treasurer->id, $editable->refresh()->recorded_by);

        $finance = app(Finances::class);
        $finance->sale($treasurer, $project, $sold, $this->today, 8, 100);
        $finance->useHarvest($treasurer, $project, $used, $this->today, 8, HarvestUsePurpose::Retained);
        app(Issues::class)->report($treasurer, $project, 'harvest', 'Damage', $this->today, 'Observed damage', ['harvest_id' => $linked]);
        $this->getJson("$url/harvests/{$sold->id}?workspace=1")->assertOk()->assertJsonPath('correction_block', 'Sales are linked to this harvest.');
        $this->getJson("$url/harvests/{$used->id}?workspace=1")->assertOk()->assertJsonPath('correction_block', 'Stock uses are linked to this harvest.');
        $this->getJson("$url/harvests/{$linked->id}?workspace=1")->assertOk()->assertJsonPath('correction_block', 'An issue is linked to this harvest.');
        foreach ([$sold, $used, $linked] as $dependent) {
            $this->postJson("$url/harvests/{$dependent->id}/corrections", $this->harvestCorrection('5'))->assertUnprocessable();
            self::assertSame('10.000', $dependent->refresh()->quantity);
        }

        $final = $this->actingAs($treasurer)->postJson("$url/harvests", $this->harvestPayload('final', '5'))->assertCreated()->json('id');
        $changeFinal = "$url/harvests/$final/corrections";
        $this->actingAs($this->admin)->postJson($changeFinal, ['harvest_date' => $this->yesterday] + $this->harvestCorrection('6'))->assertUnprocessable();
        $this->getJson("$url/performance")->assertOk()->assertJsonPath('total_kg', '55.125')
            ->assertJsonPath('performance', 'Above Estimate')->assertJsonPath('variance_kg', '25.125')
            ->assertJsonPath('achievement_percent', '183.75')->assertJsonPath('timing', 'Early');
        $stock->record($treasurer, $project, $unit, $input, $this->today, 10, 'Next cycle');
        $this->getJson("$url/harvests/$final?workspace=1")->assertOk()
            ->assertJsonPath('correction_block', 'A later production cycle is recorded on this unit.');
        $this->postJson($changeFinal, $this->harvestCorrection('6'))->assertUnprocessable();
    }

    public function test_harvest_http_audit_rollback_completed_history_and_retired_writers(): void
    {
        [$project, $input, $unit, $treasurer] = $this->production();
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 20, 'Stocked');
        $base = $this->productionUrl($project);
        $url = $this->harvestCycleUrl($project, $cycle);
        $payload = $this->harvestPayload('final', '30');
        $failAudit = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $audit) use (&$failAudit, $project): void {
            if ($failAudit && $audit->project_id === $project->id && $audit->action === 'harvest_recorded') {
                $audit->actor_id = null;
            }
        });
        $this->actingAs($treasurer)->postJson("$url/harvests", $payload)->assertInternalServerError()
            ->assertJsonPath('message', 'The project production request could not be completed.');
        self::assertSame(ProductionCycleStatus::Growing, $cycle->refresh()->status);
        self::assertSame(0, $cycle->harvests()->count());
        self::assertSame(0, ProjectAuditLog::where('project_id', $project->id)->where('action', 'harvest_recorded')->count());
        $legacy = ['cycle_id' => $cycle->id, 'harvest_date' => $this->today, 'quantity' => '30', 'unit' => 'kg'];
        $this->postJson("$base/harvests", $legacy)->assertGone();
        $this->actingAs($this->fo)->postJson("/field-officer/projects/{$project->id}/harvests", $legacy)->assertGone();
        $this->actingAs($this->admin)->postJson("/admin/projects/{$project->id}/harvests", $legacy)->assertGone();
        self::assertSame(0, $cycle->harvests()->count());

        $failAudit = false;
        $id = $this->actingAs($treasurer)->postJson("$url/harvests", $payload)->assertCreated()->json('id');
        $this->putJson("$base/harvests/$id", ['quantity' => '99'] + $legacy)->assertGone();
        $this->actingAs($this->admin);
        app(ProjectStatusTransitions::class)->complete($this->admin, $project, 'Confirmed graduation', $this->today, true);
        $this->postJson("$url/harvests/$id/corrections", $this->harvestCorrection('8'))->assertUnprocessable();
        $this->actingAs($treasurer)->postJson("$url/production-loss", ['incident_on' => $this->today, 'title' => 'Late loss', 'description' => 'Closed'])->assertUnprocessable();
        $this->actingAs($treasurer)->postJson("$url/harvests", $this->harvestPayload('partial', '1'))->assertUnprocessable();
        $this->postJson("$url/harvests", $payload)->assertCreated()->assertJsonPath('id', $id);
        $this->getJson("$url/harvests/$id")->assertOk()->assertJsonPath('quantity', '30.000');
        self::assertSame($id, $this->harvestAudit($id, 'harvest_recorded')->record_id);
    }

    public function test_harvest_http_final_blocks_a_competing_postgresql_insert(): void
    {
        [$project, $input, $unit, $treasurer] = $this->production();
        $cycle = app(Stocking::class)->record($treasurer, $project, $unit, $input, $this->today, 20, 'Stocked');
        $url = $this->harvestCycleUrl($project, $cycle);
        $this->actingAs($treasurer)->postJson("$url/harvests", $this->harvestPayload('final', '30'))->assertCreated();

        $config = config('database.connections.pgsql');
        self::assertSame(['pgsql', '127.0.0.1', '55433', 'assocmap_phase1_test', 'disable'], array_map(fn ($key) => $config[$key], ['driver', 'host', 'port', 'database', 'sslmode']));
        self::assertEmpty($config['url'] ?? null);
        config(['database.connections.harvest_competitor' => $config]);
        $competitor = DB::connection('harvest_competitor');
        try {
            $target = $competitor->selectOne('select current_database() as db, host(inet_server_addr()) as host, inet_server_port() as port, pg_backend_pid() as pid');
            self::assertSame(['assocmap_phase1_test', '127.0.0.1', 55433], [$target->db, $target->host, $target->port]);
            self::assertNotSame(DB::selectOne('select pg_backend_pid() as pid')->pid, $target->pid);
            $competitor->beginTransaction();
            $competitor->statement("SET LOCAL lock_timeout = '400ms'");
            try {
                $competitor->table('project_harvests')->insert([
                    'id' => (string) Str::uuid(), 'project_id' => $project->id, 'cycle_id' => $cycle->id,
                    'recorded_by' => $treasurer->id, 'kind' => 'final', 'quantity' => '20', 'harvest_date' => $this->today,
                ]);
                self::fail('The competing final should block on the uncommitted final.');
            } catch (QueryException $exception) {
                self::assertSame('55P03', $exception->errorInfo[0]);
                self::assertStringContainsString('project_harvests_one_final', $exception->errorInfo[2]);
            }
        } finally {
            $competitor->rollBack();
            DB::purge('harvest_competitor');
        }
        self::assertSame(1, $cycle->harvests()->count());
    }

    private function harvestCycleUrl(Project $project, ProjectProductionCycle $cycle): string
    {
        return $this->productionUrl($project)."/cycles/{$cycle->id}";
    }

    private function harvestPayload(string $kind, string $quantity): array
    {
        return ['operation_key' => (string) Str::uuid(), 'kind' => $kind, 'quantity' => $quantity, 'harvest_date' => $this->today];
    }

    private function harvestCorrection(string $quantity): array
    {
        return ['operation_key' => (string) Str::uuid(), 'quantity' => $quantity, 'harvest_date' => $this->today, 'reason' => 'Corrected scale reading'];
    }

    private function harvestAudit(string $id, string $action): ProjectAuditLog
    {
        return ProjectAuditLog::where('record_id', $id)->where('action', $action)->sole();
    }
}
