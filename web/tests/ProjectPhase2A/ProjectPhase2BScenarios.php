<?php

namespace Tests\ProjectPhase2A;

use App\Models\AccountRole;
use App\Models\Commodity;
use App\Models\FinanceAcceptance;
use App\Models\FinanceVerificationStatus;
use App\Models\HarvestUsePurpose;
use App\Models\HarvestWeightBasis;
use App\Models\ProductionCycleStatus;
use App\Models\ProjectAuditLog;
use App\Models\ProjectFundingSource;
use App\Models\ProjectHarvestKind;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectIssueSeverity;
use App\Models\ProjectPhoto;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\Project\AuditLogger;
use App\Services\Project\Finances;
use App\Services\Project\Harvests;
use App\Services\Project\InputReceipts;
use App\Services\Project\Issues;
use App\Services\Project\ProductionCycles;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Sites;
use App\Services\Project\Stocking;
use App\Services\Project\Units;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

trait ProjectPhase2BScenarios
{
    public function test_private_issue_and_sale_attachments_are_atomic_and_paths_stay_private(): void
    {
        [$p, $i, $u, $t] = $this->production();
        $issues = app(Issues::class);
        $image = fn () => UploadedFile::fake()->image('synthetic.png', 4, 4);
        $this->denies(fn () => $issues->report($t, $p, 'other', 'Evidence', $this->today, 'Synthetic', photos: [$image(), $this->pdf('invalid')]));
        self::assertSame(0, $p->issues()->count());
        self::assertSame([], Storage::disk('local')->allFiles('project-issues'));
        $issue = $issues->report($t, $p, 'other', 'Evidence', $this->today, 'Synthetic', photos: [$image()]);
        $photo = ProjectPhoto::query()->where('issue_id', $issue->id)->sole();
        self::assertNull($photo->published_at);
        self::assertArrayNotHasKey('path', $photo->toArray());
        $c = app(Stocking::class)->record($t, $p, $u, $i, $this->today, 10, 'Stock');
        $h = app(Harvests::class)->record($t, $p, $c, ProjectHarvestKind::Partial, $this->today, 2);
        $sale = app(Finances::class)->sale($t, $p, $h, $this->today, 1, 20, evidence: $image());
        self::assertArrayNotHasKey('evidence_key', $sale->toArray());
        Storage::disk('local')->assertExists([$sale->evidence_key, $photo->path]);
    }

    public function test_backdated_stock_cannot_borrow_later_receipts_or_displace_existing_allocations(): void
    {
        [$p, $i, $u, $t, $v, $site] = $this->production();
        $service = app(Stocking::class);
        $this->legacyInstallation($p, $site, $this->yesterday);
        app(InputReceipts::class)->record($this->secretary, $p, $i, $this->today, 50, 'pieces', 'Receiver');
        $this->denies(fn () => $service->record($t, $p, $u, $i, $this->yesterday, 101, 'Too early'));
        $cycle = $service->record($t, $p, $u, $i, $this->today, 90, 'First');
        $this->denies(fn () => $service->record($t, $p, $v, $i, $this->yesterday, 70, 'Overdraw'));
        $service->void($this->admin, $p, $cycle, 'Wrong date');
        self::assertSame($this->yesterday, $p->refresh()->actual_start_date->toDateString());
        self::assertSame(ProjectStatus::NotStarted, $p->workflow_status);
    }

    private function cageMeasurements(): array
    {
        return ['dimension_kind' => 'rectangle', 'length_m' => '5', 'width_m' => '4', 'depth_m' => '2',
            'dimension_reason' => 'Verified synthetic cage', 'dimension_confirmed' => '1'];
    }

    private function production(): array
    {
        $seaweed = $this->commodity->name === 'Seaweed';
        if (! $seaweed) {
            $this->commodity = Commodity::query()->firstOrCreate(['name' => 'Tilapia']);
        }
        $p = $this->approve();
        if ($seaweed) {
            $p->forceFill(['production_system' => 'Seaweed line cultivation'])->save();
        }
        $s = $this->pin($p);
        app(Sites::class)->setReadiness($this->fo, $p, $s, true, 0, 'Site verified');
        $i = $this->input($p);
        app(InputReceipts::class)->record($this->secretary, $p, $i, $this->yesterday, 100, 'pieces', 'Receiver');
        $units = app(Units::class);
        $ready = [];
        foreach (['A', 'B'] as $name) {
            $unit = $units->create($this->fo, $p, $s, $name, $seaweed ? 'seaweed line cultivation' : 'Cage');
            $units->inspect($this->fo, $p, $s, $unit, $this->yesterday, 'Ready', dimensions: $seaweed ? [
                'dimension_kind' => 'lines', 'line_count' => 2, 'line_length_m' => '10',
                'dimension_reason' => 'Verified synthetic lines', 'dimension_confirmed' => '1',
            ] : $this->cageMeasurements());
            $ready[] = $unit;
        }
        $t = User::factory()->create();
        $this->assignOfficer($this->association, $t, $this->today, null, 'treasurer');

        return [$p, $i, $ready[0], $t, $ready[1], $s];
    }

    public function test_stocking_rechecks_roles_balances_and_void_while_suspended(): void
    {
        [$p, $i, $u, $t, $v, $s] = $this->production();
        $service = app(Stocking::class);
        $stock = fn ($actor, $unit, $count, $reason = null) => $service->record($actor, $p, $unit, $i, $this->today, $count, 'Stock', reason: $reason);
        foreach ([$this->secretary, $this->otherSecretary, $this->formerFo, $this->fo, $this->admin] as $actor) {
            $this->denies(fn () => $stock($actor, $u, 5));
        }
        $this->denies(fn () => $stock($t, $u, '1.5'));
        $this->denies(fn () => $service->record($t, $p, $u, $i, $this->future(), 5, 'Stock'));
        $cycle = $stock($t, $u, 80);
        self::assertSame(ProjectStatus::Ongoing, $p->refresh()->workflow_status);
        $this->denies(fn () => $stock($t, $u, 1));
        $this->denies(fn () => $stock($t, $v, 21));
        $this->denies(fn () => $service->correct($this->fo, $p, $cycle, 50, 'Count'));
        $this->denies(fn () => $service->correct($this->admin, $p, $cycle, 101, 'Count'));
        $service->correct($this->admin, $p, $cycle, 50, 'Count');
        self::assertSame(50, (int) $cycle->refresh()->stocked_count);
        $other = $stock($t, $v, 50);
        $balance = fn () => app(InputReceipts::class)->balance($this->admin, $p, $i)['available'];
        self::assertSame('0.000', $balance());
        $service->void($this->admin, $p, $other, 'Wrong unit');
        self::assertSame('50.000', $balance());
        app(ProjectStatusTransitions::class)->suspend($this->admin, $p, 'Review', $this->today);
        $this->denies(fn () => $stock($t, $v, 5));
        $service->void($this->admin, $p, $cycle, 'Wrong date');
        self::assertSame('100.000', $balance());
        self::assertNull($p->refresh()->actual_start_date);
        self::assertSame(ProjectStatus::Suspended, $p->workflow_status);
        app(ProjectStatusTransitions::class)->resume($this->admin, $p, 'Done', $this->today, reviewed: true);
        self::assertSame(ProjectStatus::NotStarted, $p->refresh()->workflow_status);
        self::assertSame(2, ProjectAuditLog::query()->where('project_id', $p->id)->where('action', 'stocking_voided')->count());
    }

    public function test_forecast_snapshot_adjustment_and_final_performance(): void
    {
        [$p, $i, $u, $t] = $this->production();
        $plans = app(ProductionCycles::class);
        $this->denies(fn () => $plans->defaults($this->fo, $p, '1', '1', 1));
        $this->denies(fn () => $plans->defaults($this->admin, $p, '1.1', '1', 1));
        $plans->defaults($this->admin, $p, '0.7', '1', 1);
        $c = app(Stocking::class)->record($t, $p, $u, $i, $this->yesterday, 100, 'First');
        $plans->defaults($this->admin, $p, '0.1', '2', 10);
        self::assertSame('Harvest Due Today', $plans->monitor($t, $p, $c)['schedule']);
        $plans->adjust($this->fo, $p, $c, 'Revised', '0.8');
        self::assertSame('80.000', $plans->monitor($t, $p, $c)['expected_kg']);
        self::assertSame('70.000', $c->refresh()->expected_kg);
        $h = app(Harvests::class);
        $partial = $h->record($t, $p, $c, ProjectHarvestKind::Partial, $this->today, 40);
        $this->denies(fn () => app(Stocking::class)->void($this->admin, $p, $c, 'Wrong date'));
        $this->denies(fn () => $h->record($t, $p, $c, ProjectHarvestKind::Final, $this->yesterday, 30));
        $this->denies(fn () => $h->record($t, $p, $c, ProjectHarvestKind::Final, $this->today, 0));
        self::assertNull($h->performance($t, $p, $c)['performance']);
        $h->record($t, $p, $c, ProjectHarvestKind::Final, $this->today, 30);
        $this->denies(fn () => $h->record($t, $p, $c, ProjectHarvestKind::Final, $this->today, 1));
        $result = $h->performance($t, $p, $c);
        self::assertSame('70.000', $result['total_kg']);
        self::assertSame('Met Estimate', $result['performance']);
        self::assertSame('100.00', $result['achievement_percent']);
        self::assertSame('On Time', $result['timing']);
        self::assertSame(1, $result['completed_cycles']);
    }

    public function test_fallback_sale_reservations_review_and_role_changes(): void
    {
        [$p, $i, $u, $t] = $this->production();
        $reappoint = $this->vacateTestOffice('treasurer');
        $c = app(Stocking::class)->record($this->fo, $p, $u, $i, $this->today, 50, 'First', reason: 'Absent');
        $h = app(Harvests::class)->record($this->fo, $p, $c, ProjectHarvestKind::Partial, $this->today, 40, reason: 'Absent');
        $f = app(Finances::class);
        $sale = $f->sale($this->fo, $p, $h, $this->today, '30.125', '10.01', reason: 'Absent');
        $reappoint();
        $summary = fn () => $f->summary($t, $p, $c);
        self::assertSame('301.55', $summary()['gross']);
        self::assertSame('Income Generating', $summary()['income_status']);
        $this->denies(fn () => $f->review($this->fo, $p, $sale, true));
        $this->denies(fn () => $f->sale($t, $p, $h, $this->today, 10, 5));
        $f->useHarvest($t, $p, $h, $this->today, '9.875', HarvestUsePurpose::Retained);
        self::assertSame('0.000', $summary()['available_kg'][$h->id]);
        $this->denies(fn () => $f->review($this->formerFo, $p, $sale, true));
        $this->denies(fn () => $f->review($this->admin, $p, $sale, true));
        self::assertSame('301.55', $summary()['gross']);
        self::assertNull($summary()['net']);
        self::assertSame($this->fo->id, $sale->refresh()->recorded_by);
        self::assertNull($sale->reviewed_by);
        self::assertSame(FinanceAcceptance::FieldOfficerDirect, $sale->acceptance_method);
        $this->denies(fn () => app(Harvests::class)->correct($this->admin, $p, $c, $h, $this->today, 1, 'Overdraw'));
        DB::table('field_assignments')->where('field_officer_id', $this->fo->id)->update(['field_officer_id' => $this->formerFo->id]);
        $this->fo->forceFill(['role' => AccountRole::Admin])->save();
        $this->denies(fn () => $f->correct($this->admin, $p, $sale, ['unit_price' => '10.00'], 'Price'));
        $this->denies(fn () => $f->review($this->fo, $p, $sale, true));
        $this->denies(fn () => $f->review($this->admin, $p, $sale, true));
        self::assertSame('301.55', $summary()['gross']);
    }

    public function test_return_reserves_stock_and_fo_material_edit_survives_reassignment(): void
    {
        [$p, $i, $u, $t] = $this->production();
        $c = app(Stocking::class)->record($t, $p, $u, $i, $this->today, 10, 'First');
        $h = app(Harvests::class)->record($t, $p, $c, ProjectHarvestKind::Final, $this->today, 10);
        $f = app(Finances::class);
        $sale = $f->sale($t, $p, $h, $this->today, 10, 15);
        $f->review($this->fo, $p, $sale, false, 'Check weight');
        $summary = fn () => $f->summary($t, $p, $c);
        self::assertSame('0.000', $summary()['available_kg'][$h->id]);
        self::assertSame('0.00', $summary()['gross']);
        $this->denies(fn () => $f->useHarvest($t, $p, $h, $this->today, 2, HarvestUsePurpose::Spoiled), 'available kilograms');
        $this->denies(fn () => $f->resubmit($t, $p, $sale), 'revision reason');
        $this->denies(fn () => $f->resubmit($this->fo, $p, $sale, ['quantity_sold' => 8], 'Treasurer absent'), 'current Treasurer');
        // Simulate a material FO resubmission persisted by the earlier service.
        $sale->refresh()->forceFill([
            'quantity_sold' => 8, 'status' => FinanceVerificationStatus::PendingVerification,
            'reviewed_by' => null, 'reviewed_at' => null, 'review_reason' => null,
        ])->save();
        app(AuditLogger::class)->write($this->fo, $p, 'finance_resubmitted', $sale, $this->today, 'Treasurer absent',
            old: ['quantity_sold' => '10.000'], new: ['quantity_sold' => '8.000', 'material_edit' => true]);
        self::assertSame($t->id, $sale->refresh()->recorded_by);
        self::assertSame(FinanceVerificationStatus::PendingVerification, $sale->status);
        self::assertSame('2.000', $summary()['available_kg'][$h->id]);
        $f->useHarvest($t, $p, $h, $this->today, 2, HarvestUsePurpose::Spoiled);
        $this->denies(fn () => $f->review($this->fo, $p, $sale, true), 'Independent');
        DB::table('field_assignments')->where('field_officer_id', $this->fo->id)->update(['field_officer_id' => $this->formerFo->id]);
        $this->fo->forceFill(['role' => AccountRole::Admin])->save();
        $this->denies(fn () => $f->review($this->fo, $p, $sale, true), 'cannot perform');
        $this->denies(fn () => $f->review($this->admin, $p, $sale, true), 'cannot perform');
        $f->review($this->formerFo, $p, $sale, true);
        $this->denies(fn () => $f->review($this->formerFo, $p, $sale, true), 'Only pending');
        self::assertSame($this->formerFo->id, $sale->refresh()->reviewed_by);
        self::assertSame('0.000', $summary()['available_kg'][$h->id]);
        self::assertSame('120.00', $summary()['gross']);
        self::assertSame(4, ProjectAuditLog::query()->where('record_id', $sale->id)->count());
    }

    public function test_existing_registration_damage_loss_and_resolution_keep_suspension(): void
    {
        [$p, $i, $u, $t, $v, $s] = $this->production();
        $stock = app(Stocking::class);
        $register = fn ($actor, $unit) => $stock->register($actor, $p, $unit, $this->today, 70, 'Previously stocked', ProjectFundingSource::Saad);
        $this->denies(fn () => $register($t, $u));
        $planned = app(Units::class)->create($this->fo, $p, $s, 'Planned', 'Cage');
        $this->denies(fn () => $register($this->fo, $planned));
        $c = $register($this->admin, $u);
        self::assertTrue($c->registered_existing);
        self::assertSame(ProjectStatus::Ongoing, $p->refresh()->workflow_status);
        $this->denies(fn () => $register($this->fo, $u));
        self::assertSame('100.000', app(InputReceipts::class)->balance($this->admin, $p, $i)['available']);
        $issues = app(Issues::class);
        $this->denies(fn () => $issues->report($this->otherSecretary, $p, 'site', 'Storm', $this->today, 'Damage'));
        $issue = $issues->report($this->secretary, $p, 'site', 'Storm', $this->today, 'Damage', ['site_id' => $s]);
        $sites = app(Sites::class);
        $sites->flagDamage($this->fo, $p, $s, $issue, $this->today, 'Storm damage');
        $this->denies(fn () => $register($this->fo, $v));
        $this->denies(fn () => $stock->record($t, $p, $v, $i, $this->today, 10, 'New'));
        $this->denies(fn () => $issues->resolve($this->fo, $p, $issue, $this->today, 'Done'));
        $this->denies(fn () => $issues->assess($this->formerFo, $p, $issue, ProjectIssueSeverity::Low, 'Inspect', 'Return'));
        $issues->assess($this->fo, $p, $issue, ProjectIssueSeverity::Critical, 'Inspect', 'Return');
        self::assertTrue($issues->flags($this->admin, $p)['admin_review']);
        self::assertSame(ProjectStatus::Ongoing, $p->refresh()->workflow_status);
        app(ProjectStatusTransitions::class)->suspend($this->admin, $p, 'Storm', $this->today);
        $issues->resolve($this->fo, $p, $issue, $this->today, 'Inspected');
        self::assertSame([$issue->id], $issues->flags($t, $p)['damage_issue_ids']);
        $loss = $issues->report($t, $p, 'production_loss', 'Lost', $this->today, 'Storm loss', ['cycle_id' => $c]);
        $this->denies(fn () => $issues->report($t, $p, 'production_loss', 'Repeat', $this->today, 'Storm loss', ['cycle_id' => $c]));
        $h = app(Harvests::class);
        $this->confirmRemaining($c, $loss->id);
        self::assertSame(ProductionCycleStatus::Lost, $c->refresh()->status);
        self::assertSame('Total Production Loss', $h->performance($t, $p, $c)['performance']);
        self::assertNull($h->performance($t, $p, $c)['timing']);
        $sites->clearDamage($this->fo, $p, $s, $this->today, 'Clear');
        self::assertSame(ProjectStatus::Suspended, $p->refresh()->workflow_status);
    }

    public function test_restock_purchase_link_and_verified_net_without_double_counting(): void
    {
        [$p, $i, $u, $t, $v] = $this->production();
        $f = app(Finances::class);
        $receipt = app(InputReceipts::class)->recordAdditional($this->secretary, $p, 'Fingerlings', ProjectInputCategory::StockingMaterial, 'pieces', $this->today, 100, 'Receiver');
        $own = ProjectInput::findOrFail($receipt->input_id);
        $this->denies(fn () => $f->expense($t, $p, $this->today, 'Purchase', 50, $i));
        $purchase = $f->expense($t, $p, $this->today, 'Purchase', '40.01', $own);
        $this->denies(fn () => $f->expense($t, $p, $this->today, 'Purchase', 50, $own));
        $f->review($this->fo, $p, $purchase, true);
        $investment = $f->invest($t, $p, $this->today, expense: $purchase);
        $this->denies(fn () => $f->invest($t, $p, $this->today, expense: $purchase));
        $start = fn ($unit, $plan) => app(Stocking::class)->record($t, $p, $unit, $own, $this->today, 50, 'Restock', investment: $plan);
        $this->denies(fn () => $start($u, null));
        $c = $start($u, $investment);
        $this->denies(fn () => $start($v, $investment));
        $planned = $start($v, $f->invest($t, $p, $this->today, 'Savings', 100));
        self::assertSame('0.00', $f->summary($t, $p, $planned)['net']);
        $h = app(Harvests::class)->record($t, $p, $c, ProjectHarvestKind::Partial, $this->today, 20);
        $sale = $f->sale($t, $p, $h, $this->today, 10, 10);
        $f->review($this->fo, $p, $sale, true);
        self::assertSame('59.99', $f->summary($t, $p, $c)['net']);
        self::assertFalse(app(ProjectStatusTransitions::class)->eligibility($this->admin, $p)['eligible_for_review']);
    }

    public function test_seaweed_count_weight_and_linked_existing_registration(): void
    {
        $this->commodity = Commodity::query()->firstOrCreate(['name' => 'Seaweed']);
        [$p, $i, $u, $t, $v] = $this->production();
        $receipt = app(InputReceipts::class)->recordAdditional($this->secretary, $p, 'Propagules', ProjectInputCategory::StockingMaterial, 'kg', $this->today, '50.125', 'Receiver');
        $input = ProjectInput::findOrFail($receipt->input_id);
        $stock = app(Stocking::class);
        $this->denies(fn () => $stock->register($this->fo, $p, $u, $this->today, 100, 'Existing', ProjectFundingSource::Association, $input));
        $c = $stock->register($this->fo, $p, $u, $this->today, 100, 'Existing', ProjectFundingSource::Association, $input, '10.125');
        self::assertSame('40.000', app(InputReceipts::class)->balance($this->admin, $p, $input)['available']);
        self::assertSame('No Schedule', app(ProductionCycles::class)->monitor($t, $p, $c)['schedule']);
        $h = app(Harvests::class);
        $this->denies(fn () => $h->record($t, $p, $c, ProjectHarvestKind::Partial, $this->today, 2));
        $h->record($t, $p, $c, ProjectHarvestKind::Partial, $this->today, 2, HarvestWeightBasis::Fresh);
        $this->denies(fn () => $h->record($t, $p, $c, ProjectHarvestKind::Final, $this->today, 3, HarvestWeightBasis::Dry));
        $h->record($t, $p, $c, ProjectHarvestKind::Final, $this->today, 3, HarvestWeightBasis::Fresh);
        self::assertNull($h->performance($t, $p, $c)['achievement_percent']);
    }

    public function test_independent_connection_contends_for_growing_unit_index(): void
    {
        [$p, $i, $u, $t] = $this->production();
        app(Stocking::class)->record($t, $p, $u, $i, $this->today, 70, 'First');
        $config = config('database.connections.pgsql');
        self::assertSame(['pgsql', '127.0.0.1', '55433', 'assocmap_phase1_test', 'disable'], array_map(fn ($key) => $config[$key], ['driver', 'host', 'port', 'database', 'sslmode']));
        self::assertEmpty($config['url'] ?? null);
        config(['database.connections.stock_competitor' => $config]);
        $other = DB::connection('stock_competitor');
        try {
            $target = $other->selectOne('select current_database() as db, host(inet_server_addr()) as host, inet_server_port() as port, pg_backend_pid() as pid');
            self::assertSame(['assocmap_phase1_test', '127.0.0.1', 55433], [$target->db, $target->host, $target->port]);
            self::assertNotSame(DB::selectOne('select pg_backend_pid() as pid')->pid, $target->pid);
            $other->beginTransaction();
            $other->statement("SET LOCAL lock_timeout = '400ms'");
            try {
                // A different number rules out contention on the per-unit sequence key.
                $other->table('project_production_cycles')->insert(['id' => (string) Str::uuid(), 'unit_id' => $u->id, 'project_id' => $p->id, 'commodity_id' => $p->commodity_id, 'production_system' => $p->production_system, 'cycle_number' => 2, 'funding_source' => 'saad', 'status' => 'growing', 'recorded_by' => $t->id, 'started_on' => $this->today, 'stocked_count' => 40]);
                self::fail('The competing Growing reservation should block.');
            } catch (QueryException $e) {
                self::assertSame('55P03', $e->errorInfo[0]);
                self::assertStringContainsString('project_cycles_one_growing_unit', $e->errorInfo[2]);
            }
        } finally {
            $other->rollBack();
            DB::purge('stock_competitor');
        }
    }

    public function test_simultaneous_stocking_cannot_overdraw_shared_balance(): void
    {
        [$project, $input, $firstUnit, $treasurer, $secondUnit] = $this->production();
        DB::commit();
        $worker = new Process([PHP_BINARY, __DIR__.'/stocking-race-worker.php', $treasurer->id,
            $project->id, $input->id, $secondUnit->id, $this->today], base_path(), timeout: 30);

        $stocking = app(Stocking::class);
        $parentPid = (int) DB::selectOne('select pg_backend_pid() as pid')->pid;
        try {
            DB::beginTransaction();
            DB::table('associations')->where('id', $project->association_id)->lockForUpdate()->first();
            $worker->start();
            $this->waitForStockingLock($worker, $parentPid);
            $winner = $stocking->record($treasurer, $project, $firstUnit, $input, $this->today, 70, 'Synthetic race winner');
            DB::commit();
            self::assertSame(0, $worker->wait(), $worker->getErrorOutput());
            self::assertStringContainsString('insufficient balance', $worker->getOutput());

            self::assertSame([$winner->id], $project->cycles()->pluck('id')->all());
            self::assertSame(0, $project->cycles()->where('unit_id', $secondUnit->id)->count());
            $allocation = DB::table('project_stockings')->where('input_id', $input->id)->sole();
            self::assertSame($winner->id, $allocation->cycle_id);
            self::assertSame('70.000', $allocation->quantity_used);
            self::assertSame('30.000', app(InputReceipts::class)->balance($this->admin, $project, $input)['available']);
            self::assertSame(1, ProjectAuditLog::query()->where('project_id', $project->id)->where('action', 'stocking_recorded')->count());
        } finally {
            $worker->stop(1);
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($project->cycles()->where('status', ProductionCycleStatus::Growing)->get() as $cycle) {
                $stocking->void($this->admin, $project, $cycle, 'Synthetic stocking race cleanup');
            }
        }

        self::assertSame('100.000', app(InputReceipts::class)->balance($this->admin, $project, $input)['available']);
    }

    private function waitForStockingLock(Process $worker, int $parentPid): void
    {
        $deadline = microtime(true) + 10;
        do {
            if (preg_match('/^(\d+)\R/', $worker->getOutput(), $match)) {
                $workerPid = (int) $match[1];
                self::assertNotSame($parentPid, $workerPid);
                $blocked = DB::selectOne('select cast(? as int) = any(pg_blocking_pids(cast(? as int))) as blocked', [$parentPid, $workerPid]);
                if ($blocked->blocked) {
                    return;
                }
            }
            usleep(20_000);
        } while ($worker->isRunning() && microtime(true) < $deadline);

        self::fail('The independent stocking service did not reach the held association lock.');
    }

    public function test_suspended_finance_completion_blockers_and_closed_history(): void
    {
        [$p, $i, $u, $t] = $this->production();
        $stock = app(Stocking::class);
        $cycle = $stock->record($this->admin, $p, $u, $i, $this->today, 60, 'Stock', reason: 'Treasurer absent', foUnavailableReason: 'On leave');
        self::assertSame($this->admin->id, $cycle->recorded_by);
        $statuses = app(ProjectStatusTransitions::class);
        $statuses->suspend($this->admin, $p, 'Risk', $this->today);
        $h = app(Harvests::class)->record($t, $p, $cycle, ProjectHarvestKind::Final, $this->today, 5);
        $f = app(Finances::class);
        $this->denies(fn () => $f->sale($this->otherSecretary, $p, $h, $this->today, 3, 10));
        $sale = $f->sale($t, $p, $h, $this->today, 3, 10);
        $statuses->resume($this->admin, $p, 'Reviewed', $this->today, reviewed: true);
        $this->denies(fn () => $statuses->complete($this->admin, $p, 'Done', $this->today, true), 'pending');
        $f->review($this->fo, $p, $sale, true);
        $statuses->complete($this->admin, $p, 'Graduated', $this->today, true);
        $this->denies(fn () => $f->correct($this->admin, $p, $sale, ['unit_price' => 5], 'Price'));
        $this->denies(fn () => $stock->record($t, $p, $u, $i, $this->today, 2, 'New'));
        $this->denies(fn () => app(Issues::class)->report($t, $p, 'other', 'New', $this->today, 'Closed'));
        self::assertSame('30.00', $f->summary($t, $p, $cycle)['gross']);
    }

    public function test_forecast_flags_after_partial_and_decimal_validation(): void
    {
        [$p, $i, $u, $t] = $this->production();
        $plans = app(ProductionCycles::class);
        config(['project-workflow.harvest_due_soon_days' => 2]);
        $this->denies(fn () => $plans->defaults($this->admin, $p, null, null, 1.5));
        $plans->defaults($this->admin, $p, null, null, 3);
        $cycle = app(Stocking::class)->record($t, $p, $u, $i, $this->today, 50, 'Stock');
        self::assertSame('On Track', $plans->monitor($t, $p, $cycle)['schedule']);
        $harvests = app(Harvests::class);
        $this->denies(fn () => $harvests->record($t, $p, $cycle, ProjectHarvestKind::Partial, $this->today, 1.2345));
        $partial = $harvests->record($t, $p, $cycle, ProjectHarvestKind::Partial, $this->today, '1.234');
        $this->denies(fn () => app(Finances::class)->sale($t, $p, $partial, $this->today, 1, 5.123));
        $this->travel(1)->days();
        self::assertSame('Harvest Due Soon', $plans->monitor($t, $p, $cycle)['schedule']);
        $this->travel(3)->days();
        self::assertSame('Overdue', $plans->monitor($t, $p, $cycle)['schedule']);
        $this->travelBack();
    }

    public function test_confirmed_loss_preserves_partial_yield_and_sales(): void
    {
        if (! DB::selectOne("select to_regclass('assocmap.project_cycles_accepts_zero_final_unique') as marker")->marker) {
            self::markTestSkipped('Apply the reviewed mixed-yield migration to the disposable database first.');
        }

        [$p, $i, $u, $t, $otherUnit] = $this->production();
        $c = app(Stocking::class)->record($t, $p, $u, $i, $this->today, 20, 'Stock');
        $other = app(Stocking::class)->record($t, $p, $otherUnit, $i, $this->today, 20, 'Stock');
        $service = app(Harvests::class);
        $partial = $service->record($t, $p, $c, ProjectHarvestKind::Partial, $this->today, 2);
        $finances = app(Finances::class);
        $sale = $finances->sale($t, $p, $partial, $this->today, '0.500', 10);
        $finances->review($this->fo, $p, $sale, true);
        $finances->useHarvest($t, $p, $partial, $this->today, '0.500', HarvestUsePurpose::Retained);
        $report = fn ($cycle) => app(Issues::class)->report($t, $p, 'production_loss', 'Remaining stock', $this->today, 'Storm', ['cycle_id' => $cycle]);
        $loss = $report($c);
        $unrelated = $report($other);
        $this->denies(fn () => $service->record($t, $p, $c, ProjectHarvestKind::Partial, $this->today, 0, loss: $loss));
        $this->denies(fn () => $service->record($t, $p, $c, ProjectHarvestKind::Final, $this->today, 0));
        $this->denies(fn () => $service->record($t, $p, $c, ProjectHarvestKind::Final, $this->today, 0, loss: $unrelated));
        $this->confirmRemaining($c, $loss->id);
        $this->denies(fn () => $service->record($t, $p, $c, ProjectHarvestKind::Final, $this->today, 0, loss: $loss));

        self::assertSame($loss->id, $c->refresh()->loss_issue_id);
        self::assertSame($partial->id, $c->harvests()->sole()->id);
        self::assertSame(ProductionCycleStatus::Completed, $c->refresh()->status);
        self::assertSame(ProductionCycleStatus::Growing, $other->refresh()->status);
        $performance = $service->performance($t, $p, $c);
        self::assertSame('2.000', $performance['total_kg']);
        self::assertSame(1, $performance['completed_cycles']);
        self::assertNotSame('Total Production Loss', $performance['performance']);
        $summary = $finances->summary($t, $p, $c);
        self::assertSame('5.00', $summary['gross']);
        self::assertSame('1.000', $summary['available_kg'][$partial->id]);
    }

    public function test_successive_cycles_and_expired_treasurer_cannot_reuse_stale_access(): void
    {
        [$p, $i, $u, $t] = $this->production();
        $stock = app(Stocking::class);
        $c = $stock->record($t, $p, $u, $i, $this->yesterday, 10, 'First');
        app(Harvests::class)->record($t, $p, $c, ProjectHarvestKind::Final, $this->today, 1);
        $this->denies(fn () => $stock->record($t, $p, $u, $i, $this->yesterday, 10, 'Backdated'));
        $second = $stock->record($t, $p, $u, $i, $this->today, 20, 'Next');
        self::assertSame(2, $second->cycle_number);
        DB::table('officer_terms')->where('association_id', $p->association_id)->where('position', 'treasurer')
            ->update(['starts_on' => $this->yesterday, 'ends_on' => $this->today]);
        $this->denies(fn () => app(Harvests::class)->record($t, $p, $second, ProjectHarvestKind::Final, $this->today, 1));
        $this->denies(fn () => app(Finances::class)->expense($t, $p, $this->today, 'Labor', 10, cycle: $second));
    }
}
