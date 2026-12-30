<?php

namespace Tests\ProjectPhase2A;

use App\Models\Association;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectStatus;
use App\Models\ProjectStockingStatus;
use App\Models\User;
use App\Services\Project\ApprovalImport;
use App\Services\Project\Finances;
use App\Services\Project\Harvests;
use App\Services\Project\InputReceipts;
use App\Services\Project\Issues;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Sites;
use App\Services\Project\Units;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

trait ProjectProductionHttpScenarios
{
    public function test_production_http_stocking_authority_and_fallback(): void
    {
        [$project, $input, $first, $treasurer, $second] = $this->production();
        $base = $this->productionUrl($project);
        $stock = "$base/units/{$first->id}/stocking";
        $payload = $this->stockPayload($input);
        $this->postJson($stock, $payload)->assertUnauthorized();
        $this->actingAs($this->secretary)->postJson($stock, $payload)->assertForbidden();
        $this->getJson("$base/stockable-inputs")->assertForbidden();
        $this->actingAs($this->otherSecretary)->postJson($stock, $payload)->assertNotFound();
        $this->actingAs($this->formerFo)->postJson($stock, $payload + ['fallback_reason' => 'Treasurer away'])->assertNotFound();

        $expired = User::factory()->create();
        $this->assignOfficer($this->association, $expired, $this->yesterday, $this->today, 'treasurer');
        $this->actingAs($expired)->postJson($stock, $payload)->assertForbidden();
        $this->actingAs($this->fo)->postJson($stock, $payload)->assertUnprocessable();
        $this->postJson($stock, $payload + ['fallback_reason' => 'Away', 'fo_unavailable_reason' => 'Away'])->assertUnprocessable();
        $reappoint = $this->vacateTestOffice('treasurer');
        $id = $this->postJson($stock, $payload + ['fallback_reason' => 'Treasurer away'])->assertCreated()->json('id');
        $reappoint();
        $cycle = ProjectProductionCycle::query()->findOrFail($id);
        self::assertSame($this->fo->id, $cycle->recorded_by);
        self::assertSame('treasurer', $cycle->covered_role->value);
        self::assertSame('Treasurer away', $cycle->fallback_reason);
        $audit = ProjectAuditLog::query()->where('action', 'cycle_started')->where('record_id', $id)->sole();
        self::assertSame($this->fo->id, $audit->actor_id);
        self::assertSame($this->today, $audit->effective_on->toDateString());

        $stock = "$base/units/{$second->id}/stocking";
        $this->actingAs($this->admin)->postJson($stock, $payload + ['fallback_reason' => 'Treasurer away'])->assertUnprocessable();
        $admin = $this->postJson($stock, $payload + ['fallback_reason' => 'Treasurer away', 'fo_unavailable_reason' => 'FO unavailable'])
            ->assertCreated()->json('id');
        $cycle = ProjectProductionCycle::query()->findOrFail($admin);
        self::assertSame($this->admin->id, $cycle->recorded_by);
        self::assertStringContainsString('FO unavailable', $cycle->fallback_reason);
        self::assertSame($this->fo->id, DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on')->value('field_officer_id'));

        $extraUnit = app(Units::class)->create($this->fo, $project, $first->site, 'Coverage gap cage', 'Cage');
        app(Units::class)->inspect($this->fo, $project, $first->site, $extraUnit, $this->today, 'Ready', dimensions: $this->cageMeasurements());
        $assignment = DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on');
        $coverage = (array) $assignment->sole();
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        $assignment->delete();
        $gap = "$base/units/{$extraUnit->id}/stocking";
        $gapPayload = $this->stockPayload($input);
        $this->postJson($gap, $gapPayload)->assertUnprocessable();
        $this->postJson($gap, $gapPayload + ['fallback_reason' => 'Coverage gap', 'fo_unavailable_reason' => 'No assigned FO'])->assertUnprocessable();
        $this->postJson($gap, $gapPayload + ['fallback_reason' => 'No assigned FO and Treasurer unavailable'])->assertCreated();
        DB::table('field_assignments')->insert($coverage);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

        DB::table('field_assignments')->where('association_id', $project->association_id)->whereNull('ends_on')
            ->update(['field_officer_id' => $this->formerFo->id]);
        $this->actingAs($this->fo)->postJson("$base/units/{$first->id}/stocking", $payload + ['fallback_reason' => 'Treasurer away'])->assertNotFound();
        $this->actingAs($treasurer)->getJson("$base/cycles")->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_production_http_stocking_checks_balances_and_replays(): void
    {
        [$project, $input, $first, $treasurer, $second, $site] = $this->production();
        $this->legacyInstallation($project, $site, $this->yesterday);
        $base = $this->productionUrl($project);
        $stock = "$base/units/{$first->id}/stocking";
        $another = "$base/units/{$second->id}/stocking";
        $payload = $this->stockPayload($input, 70);
        $bad = $this->extraStockInput($project, 'Seaweed propagules', 'pieces');
        $unavailable = app(Units::class)->create($this->fo, $project, $site, 'Unavailable cage', 'Cage');
        $unavailableUrl = "$base/units/{$unavailable->id}/stocking";
        $this->actingAs($treasurer)->getJson("$base/stockable-inputs")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $input->id)->assertJsonPath('data.0.available', '100.000');
        $this->getJson("$base/ready-units")->assertOk()->assertJsonCount(2, 'data');
        $this->postJson($unavailableUrl, $payload)->assertUnprocessable();
        app(Units::class)->retire($this->fo, $project, $site, $unavailable, $this->today, 'Synthetic retirement');
        $this->postJson($unavailableUrl, $payload)->assertUnprocessable();
        $this->getJson("$base/ready-units")->assertOk()->assertJsonCount(2, 'data');
        $this->postJson($stock, ['input_id' => $bad->id] + $payload)->assertUnprocessable();
        $this->postJson($stock, ['stocked_on' => $this->future()] + $payload)->assertUnprocessable();
        $this->postJson($stock, ['stocked_on' => '2026-02-30'] + $payload)->assertUnprocessable();
        $this->postJson($stock, ['stocked_count' => '1.5'] + $payload)->assertUnprocessable();
        $this->postJson($stock, ['stocked_count' => true] + $payload)->assertUnprocessable();
        $this->postJson($stock, $payload + ['kg' => '1'])->assertUnprocessable();
        $this->postJson($stock, $payload + ['project_id' => $project->id, 'recorded_by' => $this->admin->id, 'available' => '500', 'status' => 'completed'])
            ->assertUnprocessable()->assertJsonValidationErrors(['project_id', 'recorded_by', 'available', 'status']);

        $id = $this->postJson($stock, $payload)->assertCreated()->json('id');
        $balance = app(InputReceipts::class)->balance($this->admin, $project, $input);
        self::assertSame('30.000', $balance['available']);
        self::assertSame(ProjectStockingStatus::PartiallyStocked, $balance['stocking_status']);
        $this->postJson($stock, $payload)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson($stock, ['stocked_count' => 69] + $payload)->assertUnprocessable();
        $this->postJson($stock, ['operation_key' => (string) Str::uuid()] + $payload)->assertUnprocessable();
        $this->postJson($another, $payload)->assertUnprocessable();
        $this->postJson($another, $this->stockPayload($input, 31))->assertUnprocessable();
        $other = $this->postJson($another, $this->stockPayload($input, 30))->assertCreated()->json('id');
        self::assertNotSame($id, $other);
        $this->getJson("$base/ready-units")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("$base/stockable-inputs")->assertOk()->assertJsonCount(0, 'data');
        self::assertSame('0.000', $this->availableStock($project, $input));
        self::assertSame(2, $project->cycles()->count());
        self::assertSame(2, DB::table('project_stockings')->where('input_id', $input->id)->count());
        self::assertSame(2, ProjectAuditLog::query()->where('project_id', $project->id)->where('action', 'cycle_started')->count());
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        self::assertSame($this->yesterday, $project->actual_start_date->toDateString());
    }

    public function test_production_http_registration_and_nested_scope(): void
    {
        [$project, $input, $first, $treasurer, $second] = $this->production();
        $base = $this->productionUrl($project);
        $foreign = app(ApprovalImport::class)->import($this->admin, Association::query()->visibleTo($this->otherSecretary)->sole(),
            $this->commodity, $this->pdf('foreign production'), $this->review());
        $foreignSite = $this->pin($foreign);
        $foreignUnit = app(Units::class)->create($this->fo, $foreign, $foreignSite, 'Foreign', 'Cage');
        $linked = $this->stockPayload($input, 30) + ['funding_source' => 'saad'];
        $unlinked = $linked;
        unset($unlinked['input_id']);
        $unlinked['stocked_on'] = $this->yesterday;
        $firstUrl = "$base/units/{$first->id}/registration";
        $secondUrl = "$base/units/{$second->id}/registration";
        $this->actingAs($treasurer)->postJson($firstUrl, $linked)->assertForbidden();
        $this->actingAs($this->admin)->postJson("$base/units/{$foreignUnit->id}/registration", $linked)->assertNotFound();
        $this->postJson($firstUrl, ['input_id' => $this->input($foreign)->id] + $linked)->assertNotFound();
        $this->postJson($firstUrl, ['funding_source' => 'association'] + $linked)->assertUnprocessable();
        $this->postJson($this->productionUrl($foreign)."/units/{$foreignUnit->id}/registration", $unlinked)->assertUnprocessable();
        $one = $this->postJson($firstUrl, $unlinked)->assertCreated()->json('id');
        $this->getJson("$base/cycles/$one")->assertOk()->assertJsonPath('registered_existing', true);
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        self::assertSame($this->admin->id, ProjectAuditLog::query()->where('action', 'existing_cycle_registered')->where('record_id', $one)->sole()->actor_id);
        self::assertSame('100.000', $this->availableStock($project, $input));
        $this->postJson($firstUrl, ['operation_key' => (string) Str::uuid()] + $unlinked)->assertUnprocessable();
        $this->getJson($this->productionUrl($foreign)."/cycles/$one")->assertNotFound();
        $two = $this->actingAs($this->fo)->postJson($secondUrl, $linked)->assertCreated()->json('id');
        $this->postJson($secondUrl, $linked)->assertCreated()->assertJsonPath('id', $two);
        $this->getJson("$base/cycles/$two")->assertOk()->assertJsonPath('registered_existing', true)
            ->assertJsonPath('funding_source', 'saad')->assertJsonPath('stocked_count', 30);
        $this->actingAs($this->otherSecretary)->getJson("$base/cycles/$two")->assertNotFound();
        self::assertSame('70.000', $this->availableStock($project, $input));
        self::assertSame('2.00', app(InputReceipts::class)->balance($this->admin, $project, $input)['saad_accomplishment_percent']);
        self::assertFalse(DB::table('project_stockings')->where('cycle_id', $one)->exists());
        self::assertSame($this->fo->id, ProjectAuditLog::query()->where('action', 'existing_cycle_registered')->where('record_id', $two)->sole()->actor_id);
    }

    public function test_production_http_damage_status_correction_and_void(): void
    {
        [$project, $input, $first, $treasurer, $second, $site] = $this->production();
        $base = $this->productionUrl($project);
        $url = "$base/units/{$first->id}/stocking";
        $issue = app(Issues::class)->report($this->fo, $project, 'site', 'Storm', $this->today, 'Damage', ['site_id' => $site]);
        $damage = app(Sites::class)->flagDamage($this->fo, $project, $site, $issue, $this->today, 'Damage');
        $payload = $this->stockPayload($input, 50);
        $this->actingAs($treasurer)->postJson($url, $payload)->assertUnprocessable();
        $this->getJson("$base/ready-units")->assertOk()->assertJsonCount(0, 'data');
        app(Sites::class)->clearDamage($this->fo, $project, $site, $this->today, 'Repaired', $damage->id);
        $this->getJson("$base/ready-units")->assertOk()->assertJsonCount(0, 'data');
        $this->postJson($url, $payload)->assertUnprocessable();
        app(Units::class)->inspect($this->fo, $project, $site, $first, $this->today, 'Reinspected');
        $this->getJson("$base/ready-units")->assertOk()->assertJsonCount(0, 'data');
        $this->postJson($url, $payload)->assertUnprocessable();
        app(Sites::class)->setReadiness($this->fo, $project, $site, true, $site->refresh()->readiness_version, 'Site verified after repairs');
        $this->getJson("$base/ready-units")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id);
        $this->postJson($url, ['stocked_on' => $this->yesterday] + $payload)->assertUnprocessable();
        $id = $this->postJson($url, $payload)->assertCreated()->json('id');
        $correct = "$base/cycles/$id/stocking/corrections";
        $void = "$base/cycles/$id/stocking/void";
        $reason = ['operation_key' => (string) Str::uuid(), 'reason' => 'Count correction'];
        $this->postJson($correct, ['stocked_count' => 40] + $reason)->assertForbidden();
        $this->actingAs($this->admin)->postJson($correct, ['stocked_count' => 40, 'stocked_on' => $this->yesterday] + $reason)->assertUnprocessable();
        $this->postJson($correct, ['stocked_count' => 101] + $reason)->assertUnprocessable();
        $this->postJson($correct, ['stocked_count' => 40] + $reason)->assertNoContent();
        $this->postJson($correct, ['stocked_count' => 40] + $reason)->assertNoContent();
        self::assertSame('60.000', $this->availableStock($project, $input));
        self::assertSame(40, ProjectProductionCycle::findOrFail($id)->stocked_count);
        self::assertSame('40.000', DB::table('project_stockings')->where('cycle_id', $id)->value('quantity_used'));
        self::assertSame(1, ProjectAuditLog::query()->where('action', 'stocking_corrected')->where('record_id', $id)->count());

        app(ProjectStatusTransitions::class)->suspend($this->admin, $project, 'Review', $this->today);
        $this->actingAs($treasurer)->postJson("$base/units/{$second->id}/stocking", $this->stockPayload($input))->assertUnprocessable();
        $this->postJson($url, $payload)->assertCreated()->assertJsonPath('id', $id);
        $this->postJson($void, $reason)->assertForbidden();
        $this->actingAs($this->fo)->postJson("$base/units/{$second->id}/registration", $payload + ['funding_source' => 'saad'])->assertUnprocessable();
        $this->actingAs($this->admin)->postJson($void, ['operation_key' => (string) Str::uuid(), 'reason' => ' '])->assertUnprocessable();
        $voidPayload = ['operation_key' => (string) Str::uuid(), 'reason' => 'Wrong date'];
        $this->postJson($void, $voidPayload)->assertNoContent();
        $this->postJson($void, $voidPayload)->assertNoContent();
        self::assertSame('100.000', $this->availableStock($project, $input));
        self::assertNull($project->refresh()->actual_start_date);
        self::assertSame(ProjectStatus::Suspended, $project->workflow_status);
        self::assertSame(1, ProjectAuditLog::query()->where('action', 'stocking_voided')->where('record_id', $id)->count());

        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->postJson($void, ['operation_key' => (string) Str::uuid()] + $voidPayload)->assertUnprocessable();
        $this->putJson("$base/defaults", $this->defaultPayload())->assertUnprocessable();
        $this->getJson("$base/cycles/$id")->assertOk()->assertJsonPath('status', 'voided');
        $this->actingAs($treasurer)->postJson($url, $this->stockPayload($input))->assertUnprocessable();
    }

    public function test_production_http_seaweed_and_restock_investment(): void
    {
        $this->commodity = Commodity::query()->firstOrCreate(['name' => 'Seaweed']);
        [$project, $input, $first, $treasurer, $second] = $this->production();
        $kg = $this->extraStockInput($project, 'Seaweed propagules', 'kg');
        $points = $this->extraStockInput($project, 'Planting material', 'points');
        $base = $this->productionUrl($project);
        $url = "$base/units/{$first->id}/stocking";
        $data = $this->stockPayload($kg, 35);
        $this->actingAs($treasurer)->postJson($url, $data)->assertUnprocessable();
        $this->postJson($url, $data + ['kg' => '10.125'])->assertUnprocessable();
        $finance = app(Finances::class);
        $plan = $finance->invest($treasurer, $project, $this->today, 'Savings', 50);
        $this->postJson($url, $data + ['kg' => '0.1234', 'investment_id' => $plan->id])->assertUnprocessable();
        $cycle = $this->postJson($url, $data + ['kg' => '10.125', 'investment_id' => $plan->id])->assertCreated()->json('id');
        self::assertSame('89.875', $this->availableStock($project, $kg));
        self::assertSame($cycle, $plan->refresh()->cycle_id);
        self::assertSame(35, ProjectProductionCycle::findOrFail($cycle)->stocked_count);
        $this->getJson("$base/cycles/$cycle/monitoring")->assertOk()->assertJsonPath('density', '1.75 points/m · 0.50625 kg/m');
        $other = "$base/units/{$second->id}/stocking";
        $pointData = $this->stockPayload($points, 20);
        $this->postJson($other, $pointData + ['investment_id' => $plan->id])->assertUnprocessable();
        $expense = $finance->expense($treasurer, $project, $this->today, 'Purchase', 50, $points);
        $expensePlan = $finance->invest($treasurer, $project, $this->today, expense: $expense);
        $this->postJson($other, $pointData + ['investment_id' => $expensePlan->id, 'kg' => '5'])->assertUnprocessable();
        $this->postJson($other, $pointData + ['investment_id' => $expensePlan->id])->assertCreated();
        self::assertSame('80.000', $this->availableStock($project, $points));
        self::assertSame('100.000', $this->availableStock($project, $input));
    }

    public function test_production_http_forecasts_keep_baseline_and_enforce_monitoring_roles(): void
    {
        [$project, $input, $first, $treasurer, $second] = $this->production();
        config(['project-workflow.harvest_due_soon_days' => 3]);
        $base = $this->productionUrl($project);
        $defaults = $this->defaultPayload();
        $this->actingAs($this->fo)->putJson("$base/defaults", $defaults)->assertForbidden();
        $this->actingAs($this->admin)->getJson("$base/defaults")->assertOk()->assertJsonPath('data', null);
        $this->putJson("$base/defaults", ['survival_fraction' => '1.2'] + $defaults)->assertUnprocessable();
        $this->putJson("$base/defaults", $defaults)->assertNoContent();
        $this->putJson("$base/defaults", $defaults)->assertNoContent();
        $id = $this->actingAs($treasurer)->postJson("$base/units/{$first->id}/stocking", $this->stockPayload($input, 30))
            ->assertCreated()->json('id');
        $url = "$base/cycles/$id";
        $this->getJson("$url/monitoring")->assertOk()->assertJsonPath('expected_kg', '15.000')->assertJsonPath('schedule', 'Harvest Due Soon');
        $adjust = ['operation_key' => (string) Str::uuid(), 'survival_fraction' => '0.8', 'reason' => 'Field observation'];
        $this->patchJson("$url/forecast", $adjust)->assertForbidden();
        $this->actingAs($this->secretary)->getJson($url)->assertOk()->assertJsonMissingPath('fallback_reason');
        $this->getJson("$url/monitoring")->assertForbidden();
        $this->actingAs($this->admin)->patchJson("$url/forecast", $adjust)->assertForbidden();
        $this->getJson("$url/monitoring")->assertForbidden();
        $updated = ['operation_key' => (string) Str::uuid(), 'survival_fraction' => null, 'culture_duration_days' => null] + $defaults;
        $this->putJson("$base/defaults", $updated)->assertNoContent();
        $this->putJson("$base/defaults", $defaults)->assertNoContent();
        $this->getJson("$base/defaults")->assertOk()->assertJsonPath('data.survival_fraction', null);
        $this->actingAs($this->formerFo)->patchJson("$url/forecast", $adjust)->assertNotFound();
        $this->actingAs($this->fo)->patchJson("$url/forecast", ['reason' => ' '] + $adjust)->assertUnprocessable();
        $this->patchJson("$url/forecast", $adjust + ['expected_kg' => '99999'])->assertUnprocessable();
        $this->patchJson("$url/forecast", $adjust)->assertNoContent();
        $this->patchJson("$url/forecast", $adjust)->assertNoContent();
        $this->getJson("$url/monitoring")->assertOk()->assertJsonPath('expected_kg', '24.000');
        $this->getJson($url)->assertOk()->assertJsonPath('expected_kg', '15.000')->assertJsonPath('survival_fraction', '0.500000');
        self::assertSame(1, ProjectAuditLog::query()->where('action', 'cycle_adjusted')->where('record_id', $id)->count());
        $this->actingAs($this->admin)->postJson("$url/stocking/corrections", [
            'operation_key' => (string) Str::uuid(), 'stocked_count' => 25, 'reason' => 'Corrected field count',
        ])->assertNoContent();
        $this->getJson($url)->assertOk()->assertJsonPath('expected_kg', '15.000')->assertJsonPath('stocked_count', 25);
        $this->actingAs($treasurer)->getJson("$url/monitoring")->assertOk()->assertJsonPath('expected_kg', '20.000');
        $missing = $this->actingAs($treasurer)->postJson("$base/units/{$second->id}/stocking", $this->stockPayload($input, 20))
            ->assertCreated()->json('id');
        $this->getJson("$base/cycles/$missing/monitoring")->assertOk()->assertJsonPath('expected_kg', null)
            ->assertJsonPath('expected_harvest_on', null)->assertJsonPath('schedule', 'No Schedule')->assertJsonPath('estimate_flag', 'No Estimate');

        app(Harvests::class)->record($treasurer, $project, ProjectProductionCycle::findOrFail($id), ProjectHarvestKind::Partial, $this->today, 5);
        $correction = ['operation_key' => (string) Str::uuid(), 'stocked_count' => 20, 'reason' => 'After harvest'];
        $this->actingAs($this->admin)->postJson("$url/stocking/corrections", $correction)->assertUnprocessable();
        $this->postJson("$url/stocking/void", ['operation_key' => (string) Str::uuid(), 'reason' => 'After harvest'])->assertUnprocessable();
    }

    public function test_production_http_retries_after_independent_database_lock(): void
    {
        [$project, $input, $first, $treasurer] = $this->production();
        $url = $this->productionUrl($project)."/units/{$first->id}/stocking";
        $payload = $this->stockPayload($input);
        $config = config('database.connections.pgsql');
        self::assertSame(['pgsql', '127.0.0.1', '55433', 'assocmap_phase1_test', 'disable'], array_map(fn ($key) => $config[$key], ['driver', 'host', 'port', 'database', 'sslmode']));
        self::assertEmpty($config['url'] ?? null);
        config(['database.connections.production_blocker' => $config]);
        $blocker = DB::connection('production_blocker');
        try {
            $target = $blocker->selectOne('select current_database() as db, host(inet_server_addr()) as host, inet_server_port() as port, pg_backend_pid() as pid');
            self::assertSame(['assocmap_phase1_test', '127.0.0.1', 55433], [$target->db, $target->host, $target->port]);
            self::assertNotSame(DB::selectOne('select pg_backend_pid() as pid')->pid, $target->pid);
            $blocker->beginTransaction();
            $blocker->statement("SET LOCAL lock_timeout = '400ms'");
            // This holds off the stock INSERT while a request uses fixtures visible only to its connection.
            $blocker->statement('LOCK TABLE assocmap.project_stockings IN SHARE MODE');
            DB::statement("SET LOCAL lock_timeout = '400ms'");
            Log::spy();
            $this->actingAs($treasurer)->postJson($url, $payload)->assertInternalServerError();
            Log::shouldHaveReceived('error')->with('Association database request failed.', \Mockery::on(
                fn (array $details) => $details['sqlstate'] === '55P03' && $details['route'] === 'projects.production.stock',
            ))->once();
            self::assertSame(0, $project->cycles()->count());
        } finally {
            $blocker->rollBack();
            DB::purge('production_blocker');
            DB::statement('SET LOCAL lock_timeout = DEFAULT');
        }

        $id = $this->postJson($url, $payload)->assertCreated()->json('id');
        $this->postJson($url, $payload)->assertCreated()->assertJsonPath('id', $id);
        self::assertSame(1, $project->cycles()->count());
        self::assertSame('90.000', $this->availableStock($project, $input));
    }

    public function test_production_http_audit_failure_rolls_back_and_old_writers_are_retired(): void
    {
        [$project, $input, $first, $treasurer] = $this->production();
        $base = $this->productionUrl($project);
        $stock = "$base/units/{$first->id}/stocking";
        $payload = $this->stockPayload($input);
        $failAudit = true;
        ProjectAuditLog::creating(function (ProjectAuditLog $audit) use (&$failAudit, $project): void {
            if ($failAudit && $audit->project_id === $project->id && $audit->action === 'cycle_started') {
                $audit->actor_id = null;
            }
        });
        $this->actingAs($treasurer)->postJson($stock, $payload)->assertInternalServerError()
            ->assertJsonPath('message', 'The project production request could not be completed.');
        self::assertSame(0, $project->cycles()->count());
        self::assertSame(0, DB::table('project_stockings')->where('project_id', $project->id)->count());
        self::assertSame(0, ProjectAuditLog::query()->where('project_id', $project->id)->whereIn('action', ['stocking_recorded', 'project_stocking_status', 'cycle_started'])->count());
        self::assertSame('100.000', $this->availableStock($project, $input));
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
        $this->postJson("$base/stocking", $payload)->assertGone();
        $this->actingAs($this->fo)->putJson("$base/".Str::uuid().'/target', ['window_starts_on' => $this->today])->assertGone();
        $this->postJson("/field-officer/projects/{$project->id}/deliveries", ['cycle_selection' => 'new'])->assertGone();
        $this->actingAs($this->admin)->putJson("/admin/commodities/{$project->commodity_id}/harvest-window", ['harvest_start_days' => 5])->assertGone();
        self::assertSame(0, $project->cycles()->count());

        $failAudit = false;
        $this->actingAs($treasurer)->postJson($stock, $payload)->assertCreated();
        self::assertSame('90.000', $this->availableStock($project, $input));
    }

    public function test_production_workspace_exposes_scoped_cycles_and_role_actions(): void
    {
        $this->withoutVite();
        [$project, $input, $first, $treasurer, $second] = $this->production();
        $base = $this->productionUrl($project);
        $urls = fn (string $route, array $query = []) => route($route, ['project' => $project, 'tab' => 'production'] + $query);
        $member = $urls('member.projects.show');
        $admin = $urls('admin.projects.show');
        $field = $urls('field-officer.projects.show');

        $this->actingAs($treasurer)->get($base)->assertRedirect($member);
        $this->get($member)->assertOk()->assertSee('+ Start New Cycle')->assertSee('Available Ready units')
            ->assertDontSee('Register Existing Cycle')->assertDontSee('Production Defaults');
        $active = $this->postJson("$base/units/{$first->id}/stocking", $this->stockPayload($input, 30))->assertCreated()->json('id');
        $history = $this->postJson("$base/units/{$second->id}/stocking", $this->stockPayload($input, 20))->assertCreated()->json('id');
        app(Harvests::class)->record($treasurer, $project, ProjectProductionCycle::findOrFail($history), ProjectHarvestKind::Final, $this->today, 5);

        $response = $this->get($member.'&cycle_status=completed&unit_search=B')->assertOk();
        $records = $response->viewData('records');
        self::assertSame(1, (int) $records['summary']['Growing Cycles']);
        self::assertSame(1, (int) $records['summary']['Completed Cycles']);
        self::assertSame(0, (int) $records['summary']['Lost Cycles']);
        self::assertSame('5.000', $records['totals']->first());
        self::assertArrayNotHasKey('active', $records);
        self::assertSame($history, $records['history']->items()[0]['cycle']->id);
        $this->get($member.'&unit_search=A')->assertOk()->assertSee('record_harvest=1', false)
            ->assertSee('Active Production Cycles')->assertDontSee('Final Harvest Date');
        $this->get($member.'&production_view=harvests&harvest_kind=final')->assertOk()
            ->assertDontSee('data-production-open="harvest"', false)->assertSee('View Harvest Details');
        $this->get($member.'&production_view=harvests&cycle='.$active.'&page=2&harvest_kind=final')->assertOk()
            ->assertSee('production_view=harvests&amp;page=2&amp;harvest_kind=final', false);

        $this->get($member.'&cycle='.$active)->assertOk()->assertSee('Production Monitoring')->assertDontSee('Adjust Forecast');
        $this->actingAs($this->secretary)->get($member.'&cycle='.$active)->assertOk()
            ->assertSee('Cycle Information')->assertDontSee('View Monitoring')->assertDontSee('Correct Stocking');
        $this->actingAs($this->otherSecretary)->get($member.'&cycle='.$active)->assertNotFound();
        $this->actingAs($this->formerFo)->get($field)->assertNotFound();
        $this->actingAs($this->fo)->get($field.'&cycle='.$active)->assertOk()->assertSee('Adjust Forecast')->assertSee('View Monitoring');
        $this->get($field)->assertOk()->assertSee('Register Existing Cycle')->assertDontSee('+ Start New Cycle')->assertDontSee('Production Defaults');
        $restore = $this->vacateTestOffice('treasurer');
        $this->get($field)->assertOk()->assertSee('+ Start New Cycle');
        $restore();
        $this->actingAs($this->admin)->get($admin.'&cycle='.$active)->assertOk()
            ->assertSee('Correct Stocking')->assertSee('Void Stocking')->assertDontSee('View Monitoring');
        $this->get($admin.'&cycle='.Str::uuid())->assertNotFound();
        $this->get($admin)->assertOk()->assertSee('Production Defaults')->assertSee('Register Existing Cycle');

        app(Harvests::class)->record($treasurer, $project, ProjectProductionCycle::findOrFail($active), ProjectHarvestKind::Partial, $this->today, 5);
        $this->get($admin.'&cycle='.$active)->assertOk()->assertSee('this cycle has a harvest record')->assertDontSee('Correct Stocking')->assertDontSee('Void Stocking');
        app(ProjectStatusTransitions::class)->suspend($this->admin, $project, 'Synthetic review', $this->today);
        $this->get($admin)->assertOk()->assertDontSee('+ Start New Cycle')->assertDontSee('Register Existing Cycle')->assertDontSee('Production Defaults');
        $project->forceFill(['workflow_status' => ProjectStatus::Completed])->save();
        $this->actingAs($this->fo)->get($field.'&cycle='.$active)->assertOk()->assertDontSee('Adjust Forecast');
    }

    private function productionUrl(Project $project): string
    {
        return "/projects/{$project->id}/production";
    }

    private function stockPayload(ProjectInput $input, int $count = 10): array
    {
        return ['operation_key' => (string) Str::uuid(), 'input_id' => $input->id, 'stocked_on' => $this->today,
            'stocked_count' => $count, 'notes' => 'Synthetic stocking'];
    }

    private function defaultPayload(): array
    {
        return ['operation_key' => (string) Str::uuid(), 'survival_fraction' => '0.5', 'expected_kg_each' => '1', 'culture_duration_days' => 3];
    }

    private function availableStock(Project $project, ProjectInput $input): string
    {
        return app(InputReceipts::class)->balance($this->admin, $project, $input)['available'];
    }

    private function extraStockInput(Project $project, string $item, string $unit): ProjectInput
    {
        $receipt = app(InputReceipts::class)->recordAdditional($this->secretary, $project, $item, ProjectInputCategory::StockingMaterial, $unit, $this->today, 100, 'Synthetic receiver');

        return ProjectInput::findOrFail($receipt->input_id);
    }
}
