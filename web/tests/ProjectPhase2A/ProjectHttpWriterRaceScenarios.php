<?php

namespace Tests\ProjectPhase2A;

use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectStatus;
use App\Models\ProjectUnitStatus;
use App\Models\User;
use App\Services\Project\Finances;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

trait ProjectHttpWriterRaceScenarios
{
    public function test_http_writer_session_dispatches_rollback_only_pin_request(): void
    {
        $project = $this->approve();
        $url = $this->siteUrl($project);
        $payload = [
            'operation_key' => (string) Str::uuid(), 'name' => 'Synthetic transport pin', 'barangay_id' => $this->barangay->id,
            'longitude' => 123.95, 'latitude' => 10.3,
        ];
        self::assertSame(403, ProjectHttpWriterRace::post($this->secretary, $url, $payload)->getStatusCode());
        $response = ProjectHttpWriterRace::post($this->fo, $url, $payload);
        self::assertSame(201, $response->getStatusCode());
        $site = $project->sites()->sole();
        self::assertSame($site->id, json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR)['id']);
        self::assertSame($this->fo->id, $site->recorded_by);
    }

    public static function httpWriterRaces(): array
    {
        return [
            'stock-overdraw' => ['stock-overdraw'],
            'stock-exact-balance' => ['stock-exact-balance'],
            'same-ready-unit' => ['same-ready-unit'],
            'stock-versus-registration' => ['stock-versus-registration'],
            'site-replay' => ['site-replay'],
            'inspection-replay' => ['inspection-replay'],
            'site-conflict' => ['site-conflict'],
            'inspection-conflict' => ['inspection-conflict'],
            'sale-versus-use' => ['sale-versus-use'],
            'verification-replay' => ['verification-replay'],
        ];
    }

    #[DataProvider('httpWriterRaces')]
    public function test_independent_http_writer_race(string $scenario): void
    {
        match ($scenario) {
            'site-replay', 'site-conflict' => $this->raceSitePlacement($scenario === 'site-conflict'),
            'inspection-replay', 'inspection-conflict' => $this->raceInspection($scenario === 'inspection-conflict'),
            'sale-versus-use', 'verification-replay' => $this->raceFinance($scenario === 'verification-replay'),
            default => $this->raceStocking($scenario),
        };
    }

    private function raceStocking(string $scenario): void
    {
        [$project, $input, $first, $treasurer, $second] = $this->production();
        $base = $this->productionUrl($project);
        $bothSucceed = $scenario === 'stock-exact-balance';
        $registration = $scenario === 'stock-versus-registration';
        $count = match ($scenario) {
            'stock-exact-balance' => 50,
            'same-ready-unit', 'stock-versus-registration' => 40,
            default => 70,
        };
        if ($registration || $scenario === 'same-ready-unit') {
            $second = $first;
        }
        $other = $this->stockPayload($input, $count);
        if ($registration) {
            unset($other['input_id']);
            $other['funding_source'] = 'saad';
        }
        $results = (new ProjectHttpWriterRace)->run(
            $project,
            $this->writer($treasurer, "$base/units/{$first->id}/stocking", $this->stockPayload($input, $count)),
            $this->writer(
                $registration ? $this->fo : $treasurer,
                "$base/units/{$second->id}/".($registration ? 'registration' : 'stocking'),
                $other,
            ),
        );
        $this->assertWriterStatuses($results, $bothSucceed ? [201, 201] : [201, 422], 'production');

        $growing = $project->cycles()->get();
        self::assertCount($bothSucceed ? 2 : 1, $growing);
        if ($bothSucceed) {
            self::assertEqualsCanonicalizing([$first->id, $second->id], $growing->pluck('unit_id')->all());
        }
        self::assertEqualsCanonicalizing(array_column(array_filter($results, fn ($result) => $result['status'] === 201), 'id'), $growing->modelKeys());
        foreach ($growing as $cycle) {
            self::assertSame(ProductionCycleStatus::Growing, $cycle->status);
            self::assertSame($count, $cycle->stocked_count);
            self::assertContains($cycle->unit_id, [$first->id, $second->id]);
            self::assertSame($cycle->registered_existing ? $this->fo->id : $treasurer->id, $cycle->recorded_by);
        }

        $registered = $registration && $results[1]['status'] === 201;
        self::assertSame((int) $registered, $growing->where('registered_existing', true)->count());
        $allocations = DB::table('project_stockings')->where('input_id', $input->id)->get();
        $expectedAllocations = $growing->count() - (int) $registered;
        self::assertCount($expectedAllocations, $allocations);
        self::assertEqualsCanonicalizing($growing->where('registered_existing', false)->modelKeys(), $allocations->pluck('cycle_id')->all());
        self::assertSame($count * $expectedAllocations, (int) $allocations->sum('quantity_used'));
        self::assertSame(sprintf('%d.000', 100 - $count * $expectedAllocations), $this->availableStock($project, $input));
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        self::assertCount($expectedAllocations, $this->raceAudit($project, 'stocking_recorded'));
        self::assertCount($expectedAllocations, $this->raceAudit($project, 'cycle_started'));
        self::assertCount((int) $registered, $this->raceAudit($project, 'existing_cycle_registered'));
        self::assertCount(1, $this->raceAudit($project, 'project_stocking_status'));
    }

    private function raceSitePlacement(bool $conflict): void
    {
        $project = $this->approve();
        $url = $this->siteUrl($project);
        $payload = [
            'operation_key' => (string) Str::uuid(), 'name' => 'Synthetic race pin', 'barangay_id' => $this->barangay->id,
            'longitude' => 123.95, 'latitude' => 10.3,
        ];
        $other = $conflict ? ['name' => 'Conflicting race pin'] + $payload : $payload;
        $results = (new ProjectHttpWriterRace)->run($project, $this->writer($this->fo, $url, $payload), $this->writer($this->fo, $url, $other));
        $site = $project->sites()->sole();
        $this->assertSingleReplayResult($results, $conflict, $site->id);
        self::assertSame($this->fo->id, $site->recorded_by);
        self::assertSame($results[0]['status'] === 201 ? $payload['name'] : $other['name'], $site->name);
        self::assertSame([$site->id], $this->raceAudit($project, 'site_pin_placed')->pluck('record_id')->all());

        if (! $conflict) {
            $this->actingAs($this->fo)->postJson($url, ['operation_key' => (string) Str::uuid()] + $payload)->assertCreated();
            self::assertSame(2, $project->sites()->count());
        }
    }

    private function raceInspection(bool $conflict): void
    {
        [$project, , $unit, , , $site] = $this->production();
        $url = $this->siteUrl($project, $site->id)."/units/{$unit->id}/inspections";
        $payload = ['operation_key' => (string) Str::uuid(), 'findings' => 'Race inspection', 'inspected_on' => $this->today];
        $other = $conflict ? ['findings' => 'Conflicting race inspection'] + $payload : $payload;
        $results = (new ProjectHttpWriterRace)->run($project, $this->writer($this->fo, $url, $payload), $this->writer($this->fo, $url, $other));
        $history = DB::table('project_unit_inspections')->where('unit_id', $unit->id);
        self::assertSame(2, $history->count());
        $inspection = $history->whereNotNull('operation_key')->sole();
        $this->assertSingleReplayResult($results, $conflict, $inspection->id);
        self::assertSame($this->fo->id, $inspection->inspected_by);
        self::assertSame($results[0]['status'] === 201 ? $payload['findings'] : $other['findings'], $inspection->findings);
        self::assertSame(ProjectUnitStatus::Ready, $unit->refresh()->status);
        self::assertSame($inspection->findings, $unit->inspection_findings);
        $audit = $this->raceAudit($project, 'unit_inspected')->where('record_id', $unit->id);
        self::assertCount(2, $audit);
        self::assertCount(1, $audit->filter(fn ($entry) => $entry->new_values['inspection_id'] === $inspection->id));
    }

    private function raceFinance(bool $verification): void
    {
        [$project, $cycle, $treasurer, $harvest] = $this->financeHarvest();
        $base = $this->financeHarvestUrl($project, $harvest);
        $sale = $this->salePayload('70');
        if ($verification) {
            $id = $this->actingAs($treasurer)->postJson("$base/sales", $sale)->assertCreated()->json('id');
            $review = $this->writer($this->admin, $this->financeUrl($project)."/sales/$id/review", $this->reviewPayload());
            $results = (new ProjectHttpWriterRace)->run($project, $review, $review);
            $this->assertWriterStatuses($results, [204, 204]);
            self::assertSame([$id], $this->raceAudit($project, 'finance_verified')->pluck('record_id')->all());
        } else {
            $results = (new ProjectHttpWriterRace)->run(
                $project,
                $this->writer($treasurer, "$base/sales", $sale),
                $this->writer($treasurer, "$base/uses", $this->usePayload('70')),
            );
            $this->assertWriterStatuses($results, [201, 422], 'finance');
            self::assertCount(0, $this->raceAudit($project, 'finance_verified'));
        }
        $sold = (int) DB::table('project_harvest_sales')->where('harvest_id', $harvest->id)->sum('quantity_sold');
        $used = (int) DB::table('project_harvest_uses')->where('harvest_id', $harvest->id)->sum('quantity_used');
        self::assertSame(70, $sold + $used);
        self::assertCount(1, $this->raceAudit($project, 'finance_submitted'));
        $summary = app(Finances::class)->summary($this->admin, $project, $cycle);
        self::assertSame('30.000', $summary['available_kg'][$harvest->id]);
        self::assertSame($verification ? '7000.00' : '0.00', $summary['gross']);
    }

    private function writer(User $actor, string $path, array $payload): array
    {
        return ['actor_id' => $actor->id, 'path' => $path, 'payload' => $payload];
    }

    private function assertWriterStatuses(array $results, array $expected, ?string $domainField = null): void
    {
        self::assertEqualsCanonicalizing($expected, array_column($results, 'status'));
        foreach ($results as $result) {
            if ($result['status'] === 422) {
                self::assertSame([$domainField], $result['fields']);
            }
        }
    }

    private function assertSingleReplayResult(array $results, bool $conflict, string $id): void
    {
        $this->assertWriterStatuses($results, $conflict ? [201, 422] : [201, 201], 'operation_key');
        foreach ($results as $result) {
            if ($result['status'] === 201) {
                self::assertSame($id, $result['id']);
            }
        }
    }

    private function raceAudit(Project $project, string $action): Collection
    {
        return ProjectAuditLog::query()->where('project_id', $project->id)->where('action', $action)->get();
    }
}
