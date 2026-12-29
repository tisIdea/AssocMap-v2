<?php

namespace Tests\ProjectPhase2A;

use App\Models\ProjectAuditLog;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectUnit;
use App\Services\Project\Harvests;
use App\Services\Project\Stocking;
use App\Services\Project\UnitDimensions;
use App\Services\Project\Units;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait UnitDimensionScenarios
{
    public function test_verified_measurements_and_density_use_exact_physical_methods(): void
    {
        [$project,,$unit] = $this->production();
        $this->assertSame('2.5 fish/m³', UnitDimensions::density($unit->refresh(), 100));
        foreach ([
            ['Milkfish', 'Cage culture', 'circle', ['diameter_m' => '2', 'depth_m' => '1'], '31.830989 fish/m³'],
            ['Tilapia', 'Pond culture', 'pond', ['length_m' => '2.5', 'width_m' => '2', 'depth_m' => '1.25'], '20 fish/m²'],
            ['Milkfish', 'Pond culture', 'measured_pond', ['area_m2' => '12.5'], '8 fish/m²'],
            ['Seaweed', 'Seaweed line cultivation', 'lines', ['line_count' => 2, 'line_length_m' => '5'], '10 points/m · 0.3125 kg/m'],
            ['Seaweed', 'Seaweed line cultivation', 'measured_lines', ['total_length_m' => '12.5'], '8 points/m · 0.25 kg/m'],
        ] as [$commodity,$system,$kind,$values,$expected]) {
            $project->commodity->name = $commodity;
            $project->production_system = $system;
            $data = $values + ['dimension_kind' => $kind, 'dimension_confirmed' => '1', 'dimension_reason' => 'Physical check'];
            $measured = (new ProjectUnit)->forceFill(UnitDimensions::verified($this->fo, $project, $data));
            self::assertSame($expected, UnitDimensions::density($measured, 100, '3.125'));
            $this->denies(fn () => UnitDimensions::verified($this->fo, $project, ['diameter_m' => '0'] + $data));
        }
        foreach (['0', '1.5', '-2', '2147483648'] as $bad) {
            $this->denies(fn () => UnitDimensions::verified($this->fo, $project, ['dimension_kind' => 'lines', 'line_count' => $bad, 'line_length_m' => '1', 'dimension_reason' => 'Check', 'dimension_confirmed' => '1']));
        }
        self::assertSame([], UnitDimensions::methods('Seaweed', 'Cage culture'));
        self::assertSame([], UnitDimensions::methods('Milkfish', 'Unclassified legacy'));
    }

    public function test_verified_snapshot_is_separate_from_reinspection_and_correction(): void
    {
        [$project,$input,$unit,$treasurer,,$site] = $this->production();
        $stock = app(Stocking::class);
        $cycle = $stock->record($treasurer, $project, $unit, $input, $this->today, 40, 'Start');
        $snapshot = UnitDimensions::snapshot($cycle->refresh());
        self::assertSame(UnitDimensions::snapshot($unit->refresh()), $snapshot);
        $data = ['width_m' => '8'] + $this->cageMeasurements();
        $units = app(Units::class);
        foreach ([$this->formerFo, $this->admin, $treasurer] as $wrong) {
            $this->denies(fn () => $units->inspect($wrong, $project, $site, $unit, $this->today, 'Measure', dimensions: $data));
        }
        foreach ([['depth_m' => '0'], ['width_m' => '1.1234'], ['area_m2' => 2], ['dimension_confirmed' => false], ['dimension_reason' => ' ']] as $bad) {
            $this->denies(fn () => $units->inspect($this->fo, $project, $site, $unit, $this->today, 'Measure', dimensions: $bad + $data));
        }
        $key = (string) Str::uuid();
        $inspection = $units->inspect($this->fo, $project, $site, $unit, $this->today, 'Measure', $key, $data);
        self::assertSame($inspection->id, $units->inspect($this->fo, $project, $site, $unit, $this->today, 'Measure', $key, $data)->id);
        $this->denies(fn () => $units->inspect($this->fo, $project, $site, $unit, $this->today, 'Measure', $key, $this->cageMeasurements()));
        $stock->correct($this->admin, $project, $cycle, 20, 'Recount');
        self::assertSame('8.000', $unit->refresh()->width_m);
        self::assertSame($snapshot, UnitDimensions::snapshot($cycle->refresh()));
        self::assertSame('0.5 fish/m³', UnitDimensions::density($cycle, $cycle->stocked_count));
        self::assertSame(2, ProjectAuditLog::where('record_id', $unit->id)->where('action', 'unit_dimensions_verified')->where('actor_id', $this->fo->id)->count());
        foreach ([[$cycle, ['width_m' => 8]], [$unit, ['line_count' => 1]], [$unit, ['depth_m' => null]]] as [$target,$values]) {
            try {
                DB::transaction(fn () => DB::table($target->getTable())->where('id', $target->id)->update($values));
                self::fail('Unprotected measurements');
            } catch (QueryException $error) {
                self::assertSame('23514', $error->getCode());
            }
        }
    }

    public function test_missing_dimensions_preserve_history_and_require_actual_date_confirmation(): void
    {
        [$project,$input,,$treasurer,,$site] = $this->production();
        $units = app(Units::class);
        $unit = $units->create($this->fo, $project, $site, 'Legacy cage', 'Cage');
        $units->inspect($this->fo, $project, $site, $unit, $this->today, 'Ready');
        $base = $this->productionUrl($project);
        $this->actingAs($treasurer)->postJson("$base/units/$unit->id/stocking", $this->stockPayload($input))->assertUnprocessable();
        $historical = ['stocked_on' => $this->yesterday, 'funding_source' => 'saad', 'stocked_count' => 5, 'notes' => 'Existing', 'operation_key' => (string) Str::uuid()];
        $id = $this->actingAs($this->admin)->postJson("$base/units/$unit->id/registration", $historical)->assertCreated()->json('id');
        $url = "$base/cycles/$id/dimensions";
        $data = ['confirmed_on' => $this->yesterday, 'operation_key' => (string) Str::uuid()] + $this->cageMeasurements();
        $this->postJson($url, $data)->assertForbidden();
        $this->actingAs($this->formerFo)->postJson($url, $data)->assertNotFound();
        $this->actingAs($this->fo)->postJson($url, ['confirmed_on' => $this->today] + $data)->assertUnprocessable();
        $this->postJson($url, ['dimension_confirmed' => '0'] + $data)->assertUnprocessable();
        $cycle = ProjectProductionCycle::findOrFail($id);
        self::assertSame('Unavailable', UnitDimensions::summary($cycle));
        $this->postJson($url, $data)->assertNoContent();
        $this->postJson($url, $data)->assertNoContent();
        $this->postJson($url, ['operation_key' => (string) Str::uuid()] + $data)->assertUnprocessable();
        self::assertSame('rectangle', $cycle->refresh()->dimension_kind);
        self::assertNull($unit->refresh()->dimension_kind);
    }

    public function test_legacy_cycle_can_close_without_dimensions_and_next_cycle_respects_closure(): void
    {
        [$project, $input, $unit, $treasurer, , $site] = $this->production();
        $this->actingAs($this->fo);
        $stock = app(Stocking::class);
        $cycle = $stock->register($this->fo, $project, $unit, $this->yesterday, 10, 'Verified history', ProjectFundingSource::Saad);
        self::assertNull($cycle->refresh()->dimension_kind);
        app(Harvests::class)->record($treasurer, $project, $cycle, ProjectHarvestKind::Final, $this->today, 10);
        $this->denies(fn () => $stock->record($treasurer, $project, $unit, $input, $this->yesterday, 2, 'Too early'), $this->today);
        $this->denies(fn () => $stock->register($this->fo, $project, $unit, $this->yesterday, 2, 'Too early', ProjectFundingSource::Saad), $this->today);
        $this->postJson($this->productionUrl($project)."/cycles/$cycle->id/dimensions", [
            'confirmed_on' => $this->yesterday, 'operation_key' => (string) Str::uuid(),
        ] + $this->cageMeasurements())->assertUnprocessable();
        $ready = $this->actingAs($treasurer)->getJson($this->productionUrl($project).'/ready-units')->assertOk();
        self::assertSame($this->today, collect($ready->json('data'))->firstWhere('id', $unit->id)['closed_on']);
        $next = $stock->record($treasurer, $project, $unit, $input, $this->today, 1, 'New cycle after closure');
        self::assertSame(2, $next->cycle_number);
        self::assertSame('rectangle', $next->dimension_kind);
        self::assertNull($cycle->refresh()->dimension_kind);
    }

    public function test_date_preview_rejects_early_receipts_and_preserves_optional_registration(): void
    {
        [$project, , $unit, $treasurer, , $site] = $this->production();
        $input = $this->extraStockInput($project, 'Tilapia fingerlings', 'pcs');
        $base = $this->productionUrl($project);
        $query = ['unit_id' => $unit->id, 'input_id' => $input->id, 'mode' => 'stock', 'stocked_on' => $this->yesterday, 'stocked_count' => 1];
        $this->actingAs($treasurer)->getJson($base.'/preview?'.http_build_query($query))->assertOk()
            ->assertJsonPath('inventory.first_receipt', $this->today)->assertJsonPath('inventory.maximum', '0.000')->assertJsonPath('exceeds', true);
        $this->postJson("$base/units/$unit->id/stocking", ['stocked_on' => $this->yesterday] + $this->stockPayload($input, 1))
            ->assertUnprocessable()->assertSee($this->today);
        app(Units::class)->inspect($this->fo, $project, $site, $unit, $this->today, 'Updated readiness');
        $this->getJson($base.'/preview?'.http_build_query($query))->assertUnprocessable()->assertSee($this->today);
        unset($query['input_id']);
        $query['mode'] = 'register';
        $this->actingAs($this->fo)->getJson($base.'/preview?'.http_build_query($query))->assertOk()
            ->assertJsonPath('inventory', null)->assertJsonPath('density', 'Unavailable');
    }

    public function test_dated_preview_preserves_later_allocations_and_rechecks_changed_balance(): void
    {
        [$project,$input,$unit,$treasurer,$another] = $this->production();
        $stock = app(Stocking::class);
        $cycle = $stock->record($treasurer, $project, $another, $input, $this->today, 80, 'Later allocation');
        $base = $this->productionUrl($project);
        $query = ['unit_id' => $unit->id, 'input_id' => $input->id, 'mode' => 'stock', 'stocked_on' => $this->yesterday, 'stocked_count' => 20];
        $url = $base.'/preview?'.http_build_query($query);
        $this->actingAs($this->secretary)->getJson($url)->assertForbidden();
        $this->actingAs($treasurer)->getJson($url)->assertOk()->assertJsonPath('inventory.on_date', '100.000')
            ->assertJsonPath('inventory.maximum', '20.000')->assertJsonPath('inventory.received', '100.000')
            ->assertJsonPath('inventory.remaining', '20.000')->assertJsonPath('density', '0.5 fish/m³')->assertJsonPath('exceeds', false);
        $stock->correct($this->admin, $project, $cycle, 81, 'Recount');
        $this->getJson($url)->assertOk()->assertJsonPath('inventory.maximum', '19.000')->assertJsonPath('exceeds', true);
        $payload = ['stocked_on' => $this->yesterday] + $this->stockPayload($input, 20);
        $this->postJson("$base/units/$unit->id/stocking", $payload)->assertUnprocessable();
        $this->postJson("$base/units/$unit->id/stocking", ['stocked_count' => 19] + $payload)->assertCreated();
    }
}
