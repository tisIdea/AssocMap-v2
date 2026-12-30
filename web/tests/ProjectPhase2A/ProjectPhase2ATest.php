<?php

namespace Tests\ProjectPhase2A;

use App\Models\AccountRole;
use App\Models\Association;
use App\Models\Barangay;
use App\Models\Commodity;
use App\Models\InventoryAction;
use App\Models\ProductionCycleStatus;
use App\Models\Project;
use App\Models\ProjectAuditLog;
use App\Models\ProjectExpense;
use App\Models\ProjectFundingSource;
use App\Models\ProjectInput;
use App\Models\ProjectInputCategory;
use App\Models\ProjectInstallation;
use App\Models\ProjectIssue;
use App\Models\ProjectProductionCycle;
use App\Models\ProjectReceiptStatus;
use App\Models\ProjectSite;
use App\Models\ProjectStatus;
use App\Models\ProjectStocking;
use App\Models\ProjectStockingStatus;
use App\Models\ProjectUnit;
use App\Models\ProjectUnitStatus;
use App\Models\User;
use App\Services\Project\ApprovalImport;
use App\Services\Project\DomainRuleException;
use App\Services\Project\InputReceipts;
use App\Services\Project\ProjectStatusGuard;
use App\Services\Project\ProjectStatusTransitions;
use App\Services\Project\Sites;
use App\Services\Project\Units;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\Support\MeetingSnapshots;
use Tests\Support\TestEnvironmentGuard;
use Tests\TestCase;
use Throwable;

final class ProjectPhase2ATest extends TestCase
{
    use AccountReviewScenarios;
    use AdminMembershipScenarios;
    use AuditReportingScenarios;
    use CriticalAccountScenarios;
    use DatabaseTransactions;
    use FinanceLifecycleScenarios;
    use InventoryLifecycleScenarios;
    use MeetingSnapshots;
    use MemberDashboardScenarios;
    use MembershipLifecycleScenarios;
    use OfficerContinuityScenarios;
    use ProductionLossScenarios;
    use ProjectAcceptanceHttpScenarios;
    use ProjectCompletionScenarios;
    use ProjectContinuationHttpScenarios;
    use ProjectFinanceHttpScenarios;
    use ProjectGalleryScenarios;
    use ProjectHarvestHttpScenarios;
    use ProjectHttpWriterRaceScenarios;
    use ProjectLegacyHttpScenarios;
    use ProjectNavigationHttpScenarios;
    use ProjectPhase2BScenarios;
    use ProjectPhase2DScenarios;
    use ProjectProductionHttpScenarios;
    use ProjectReceiptHttpScenarios;
    use ProjectSiteHttpScenarios;
    use ProjectSiteStatusScenarios;
    use ProjectStatusRequestScenarios;
    use ProjectTimelineHttpScenarios;
    use ProjectTrainingHttpScenarios;
    use ProjectVisitHttpScenarios;
    use RemainingLifecycleScenarios;
    use SingleActiveMembershipScenarios;
    use SystemUsersScenarios;
    use UnitDimensionScenarios;

    private User $admin;

    private User $fo;

    private User $formerFo;

    private User $secretary;

    private User $formerSecretary;

    private User $otherSecretary;

    private Association $association;

    private Barangay $barangay;

    private Commodity $commodity;

    private string $today;

    private string $yesterday;

    private string $approvalFixtureId;

    public function createApplication()
    {
        $expected = [
            'DB_CONNECTION' => 'pgsql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '55433',
            'DB_DATABASE' => 'assocmap_phase1_test', 'DB_TEST_DATABASE_NAME' => 'assocmap_phase1_test', 'DB_SSLMODE' => 'disable',
        ];
        foreach ($expected as $key => $value) {
            if (getenv($key) !== $value || ($_SERVER[$key] ?? $value) !== $value || ($_ENV[$key] ?? $value) !== $value) {
                throw new RuntimeException("Phase 2A requires the disposable database setting {$key}.");
            }
        }

        TestEnvironmentGuard::assertProcessIsSafe();
        foreach ([
            'APP_ENV' => 'testing', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4',
            'APP_KEY' => 'base64:'.base64_encode(str_repeat('a', 32)),
        ] as $key => $value) {
            putenv("{$key}={$value}");
            $_SERVER[$key] = $value;
            $_ENV[$key] = $value;
        }

        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        TestEnvironmentGuard::assertConfigIsUncached($app);
        // The test process inherits only the runner's verified database settings.
        $app->instance(LoadEnvironmentVariables::class, new class extends LoadEnvironmentVariables
        {
            public function bootstrap(Application $app): void {}
        });
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
            $config = $app['config'];
            TestEnvironmentGuard::isolateConfiguration($config);
            if ([$config->get('database.default'), $config->get('database.connections.pgsql.host'),
                $config->get('database.connections.pgsql.port'), $config->get('database.connections.pgsql.database'),
                $config->get('database.connections.pgsql.sslmode'),
            ] !== ['pgsql', '127.0.0.1', '55433', 'assocmap_phase1_test', 'disable']) {
                throw new RuntimeException('The resolved test configuration does not match the Phase 2A database.');
            }
        });

        $this->traitsUsedByTest = array_flip(class_uses_recursive(self::class));
        $app->make(Kernel::class)->bootstrap();
        $target = $app['db']->selectOne('select current_database() as db, host(inet_server_addr()) as host, inet_server_port() as port');
        if ([$target->db, $target->host, (int) $target->port] !== ['assocmap_phase1_test', '127.0.0.1', 55433]) {
            throw new RuntimeException('The PostgreSQL session does not match the disposable target.');
        }
        if ($this->name() === 'test_independent_http_writer_race') {
            ProjectHttpWriterRace::assertIsolatedClone();
        }

        return $app;
    }

    protected function setUp(): void
    {
        $committedRace = $this->name() === 'test_simultaneous_stocking_cannot_overdraw_shared_balance';
        if ($committedRace && getenv('ASSOCMAP_COMMIT_STOCK_RACE_FIXTURES') !== '1') {
            self::markTestSkipped('Requires separate authorization to commit disposable fixtures.');
        }
        $httpRace = $this->name() === 'test_independent_http_writer_race';
        if ($httpRace && getenv('ASSOCMAP_PHASE4B2_COMMIT_CLONE') !== '1') {
            self::markTestSkipped('Requires separate authorization and a dedicated disposable race clone.');
        }

        parent::setUp();

        if (str_starts_with($this->name(), 'test_training_')) {
            // Establish assignments before the fixed scheduling scenarios run.
            $this->trainingClock('2026-12-23 17:00:00');
        }
        $this->today = now('Asia/Manila')->toDateString();
        $this->yesterday = now('Asia/Manila')->subDay()->toDateString();
        $this->approvalFixtureId = ($committedRace ? 'stock-race-' : 'rollback-').Str::uuid();
        if ($httpRace) {
            $this->approvalFixtureId = 'phase4b2-'.ProjectHttpWriterRace::runId().'-'.$this->dataName();
        }
        Storage::fake('local');

        $this->admin = User::factory()->create(['role' => AccountRole::Admin]);
        $this->fo = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        $this->formerFo = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        $this->secretary = User::factory()->create();
        $this->formerSecretary = User::factory()->create();
        $this->otherSecretary = User::factory()->create();
        $this->barangay = $this->makeBarangay($committedRace || $httpRace);
        $this->commodity = Commodity::query()->create(['name' => 'Synthetic commodity '.Str::ulid()]);
        $this->association = $this->makeAssociation(1);
        $other = $this->makeAssociation(2);
        $this->assignOfficer($this->association, $this->formerSecretary, $this->yesterday, $this->today);
        $this->assignOfficer($this->association, $this->secretary, $this->today);
        $this->assignOfficer($other, $this->otherSecretary, $this->today);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    protected function onNotSuccessfulTest(Throwable $error): never
    {
        if ($this->name() === 'test_independent_http_writer_race' && getenv('ASSOCMAP_PHASE4B2_COMMIT_CLONE') === '1') {
            fwrite(STDOUT, ProjectHttpWriterRace::diagnostic('coordinator', $error));
        }

        parent::onNotSuccessfulTest($error);
    }

    public function test_import_reviewed_lines_append_and_reject_replays_and_wrong_actors(): void
    {
        $disk = Storage::disk('local');
        $checkedDisk = Mockery::mock($disk);
        $checkedDisk->shouldReceive('putFileAs')
            ->with('project-approvals', Mockery::type(UploadedFile::class), Mockery::type('string'), 'private')
            ->andReturnUsing($disk->putFileAs(...))->atLeast()->once();
        Storage::set('local', $checkedDisk);

        $import = app(ApprovalImport::class);
        $this->denies(fn () => $import->import($this->secretary, $this->association, $this->commodity, $this->pdf('a'), $this->review()));
        $this->denies(fn () => $import->import($this->formerFo, $this->association, $this->commodity, $this->pdf('a'), $this->review()));

        $project = $this->approve();
        $original = $project->approval_document_id;
        $site = $this->pin($project);
        $unit = app(Units::class)->create($this->fo, $project, $site, 'Allocated cage', 'Cage');
        $receipt = app(InputReceipts::class)->record($this->secretary, $project, $this->input($project),
            $this->yesterday, 10, 'pieces', 'Synthetic Receiver');
        $cycle = $this->cycle($project, $unit, 1, ProjectFundingSource::Saad, 10);
        $project->recordImplementationStart($this->today, stocking: true);
        $again = $import->import($this->fo, $this->association, $this->commodity, $this->pdf('b'), $this->review('2000'));
        self::assertSame($project->id, $again->id);
        self::assertSame($original, $again->approval_document_id);
        self::assertSame($site->id, $again->sites()->sole()->id);
        self::assertSame(ProjectStatus::Ongoing, $again->workflow_status);
        self::assertSame($cycle->id, $again->cycles()->sole()->id);
        self::assertSame('10.000', $receipt->refresh()->quantity);
        $disk->assertExists($again->approvalDocument->storage_key);
        self::assertCount(2, Storage::disk('local')->allFiles('project-approvals'));

        $this->denies(fn () => $import->import($this->admin, $this->association, $this->commodity, $this->pdf('b'), $this->review('3000')), 'duplicates');
        $variant = $this->review('05000.000');
        $variant['lines'][0]['item'] = '  FINGERLINGS ';
        $variant['lines'][0]['unit'] = ' PIECES ';
        $variant['lines'][0]['allocation_fingerprint'] = str_repeat('a', 64);
        $this->denies(fn () => $import->import($this->admin, $this->association, $this->commodity, $this->pdf('c'), $variant), 'duplicates');
        $invalid = $this->review('111');
        $invalid['lines'][] = array_replace($invalid['lines'][0], ['item' => 'Invalid', 'quantity' => '-1']);
        $this->denies(fn () => $import->import($this->admin, $this->association, $this->commodity, $this->pdf('d'), $invalid));
        $this->denies(fn () => $import->import($this->admin, $this->association, $this->commodity, $this->pdf('e'), $this->review() + ['issue_date' => $this->future()]));
        self::assertSame(7000, (int) ProjectInput::query()->where('project_id', $project->id)->sum('approved_quantity'));
        self::assertCount(2, Storage::disk('local')->allFiles('project-approvals'));
        self::assertSame(2, ProjectAuditLog::query()->where('project_id', $project->id)->where('action', 'approval_imported')->count());
    }

    public function test_append_and_void_respect_project_status_and_receipt_or_issue_dependencies(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $approval = app(ApprovalImport::class);
        $statuses = app(ProjectStatusTransitions::class);
        $receipts = app(InputReceipts::class);
        $this->denies(fn () => $approval->voidAllocation($this->fo, $project, $input, 'Duplicate', $this->today));
        $this->denies(fn () => $approval->voidAllocation($this->admin, $project, $input, ' ', $this->today));
        $receipts->record($this->secretary, $project, $input, $this->today, 10, 'pieces', 'Synthetic Receiver');
        $this->denies(fn () => $approval->voidAllocation($this->admin, $project, $input, 'Duplicate', $this->today), 'receipts or related');

        $approval->import($this->fo, $this->association, $this->commodity, $this->pdf('supplement'), $this->review('1700'));
        $unused = ProjectInput::query()->where('project_id', $project->id)->where('approved_quantity', 1700)->sole();
        $statuses->suspend($this->admin, $project, 'Inspection needed', $this->today);
        $this->denies(fn () => $approval->import($this->fo, $this->association, $this->commodity, $this->pdf('next'), $this->review('1600')), 'current project status');
        $this->denies(fn () => $approval->voidAllocation($this->admin, $project, $unused, 'Duplicate', $this->today), 'current project status');
        $statuses->resume($this->admin, $project, 'Reviewed', $this->today, reviewed: true);
        $approval->voidAllocation($this->admin, $project, $unused, 'Unused, incorrect approval', $this->today);
        self::assertSame($this->admin->id, $unused->refresh()->voided_by);
        self::assertSame('Unused, incorrect approval', ProjectAuditLog::query()->where('record_id', $unused->id)->where('action', 'approval_voided')->sole()->reason);
    }

    public function test_assigned_officer_absence_requires_explicit_admin_explanation_and_retains_assignment(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $receipts = app(InputReceipts::class);
        $record = fn ($reason, $absence) => $receipts->record($this->admin, $project, $input, $this->today, 10, 'pieces', 'Receiver', $reason, $absence);
        $this->denies(fn () => $record('Secretary absent', null));
        $this->denies(fn () => $record('Secretary absent', ' '));
        $this->denies(fn () => $record('', 'On leave'));
        $receipt = $record('Secretary absent', 'On leave');
        self::assertSame($this->admin->id, $receipt->recorded_by);
        self::assertStringContainsString('On leave', ProjectAuditLog::query()->where('record_id', $receipt->id)->sole()->reason);
        $reappoint = $this->vacateTestOffice('secretary');
        self::assertSame($this->fo->id, $receipts->record($this->fo, $project, $input, $this->today, 5, 'pieces', 'Receiver', 'Secretary absent')->recorded_by);
        $reappoint();
    }

    public function test_receipt_rollups_fallback_and_append_only_correction(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $receipts = app(InputReceipts::class);
        self::assertSame(ProjectReceiptStatus::NotReceived, $receipts->balance($this->secretary, $project, $input)['receipt_status']);
        $first = $receipts->record($this->secretary, $project, $input, $this->yesterday, '4800', 'pieces', 'Synthetic Receiver');
        self::assertSame(ProjectReceiptStatus::PartiallyReceived, $receipts->balance($this->admin, $project, $input)['receipt_status']);
        $reappoint = $this->vacateTestOffice('secretary');
        $second = $receipts->record($this->fo, $project, $input, $this->today, '200', 'Pieces', 'Synthetic Receiver', 'Secretary unavailable');
        $reappoint();
        self::assertSame($this->fo->id, $second->recorded_by);
        self::assertSame('secretary', $second->covered_role->value);
        self::assertSame($this->today, $second->received_on->toDateString());
        self::assertLessThan(60, abs($second->submitted_at->getTimestamp() - now()->getTimestamp()));
        self::assertSame(ProjectReceiptStatus::FullyReceived, $receipts->balance($this->admin, $project, $input)['receipt_status']);

        $correction = $receipts->correct($this->admin, $project, $input, $second, $this->today, '300', 'pieces', 'Synthetic Receiver', 'Packing slip verified');
        self::assertSame($second->id, $correction->replaces_receipt_id);
        self::assertSame('200.000', $second->refresh()->quantity);
        self::assertSame('4800.000', $first->refresh()->quantity);
        $balance = $receipts->balance($this->admin, $project, $input);
        self::assertSame('100.000', $balance['held_excess']);
        self::assertSame('5000.000', $balance['available']);
        $receipts->revise($this->fo, $project, $input, $correction, InventoryAction::Verify, ['operation_key' => (string) Str::uuid()]);
        $balance = $receipts->balance($this->admin, $project, $input);
        self::assertSame(ProjectReceiptStatus::ExcessReceived, $balance['receipt_status']);
        self::assertSame(ProjectStockingStatus::Unstocked, $balance['stocking_status']);
        self::assertSame('5100.000', $balance['available']);
        self::assertSame('102.00', $balance['saad_accomplishment_percent']);
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);
        self::assertCount(2, ProjectAuditLog::query()->whereIn('record_id', [$second->id, $correction->id])->whereNotNull('reason')->get());

        $additional = $receipts->recordAdditional($this->secretary, $project, 'Association feed', ProjectInputCategory::Feed,
            'kg', $this->today, 20, 'Synthetic Receiver')->input;
        self::assertSame(ProjectFundingSource::Association, $additional->funding_source);
        $summary = $receipts->balance($this->secretary, $project, $additional);
        self::assertSame(ProjectReceiptStatus::Received, $summary['receipt_status']);
        self::assertNull($summary['saad_accomplishment_percent']);
    }

    public function test_receipts_reject_wrong_association_ended_terms_missing_fallback_and_invalid_data(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $receipts = app(InputReceipts::class);
        foreach ([$this->formerSecretary, $this->otherSecretary, $this->formerFo, $this->admin] as $actor) {
            $this->denies(fn () => $receipts->record($actor, $project, $input, $this->today, 5, 'pieces', 'Synthetic Receiver', 'Unavailable'));
        }
        $this->denies(fn () => $receipts->record($this->formerSecretary, $project, $input, $this->today, 5, 'pieces', 'Synthetic Receiver'), 'current officer');
        $this->denies(fn () => $receipts->record($this->otherSecretary, $project, $input, $this->today, 5, 'pieces', 'Synthetic Receiver'), 'current officer');
        $this->denies(fn () => $receipts->record($this->fo, $project, $input, $this->today, 5, 'pieces', 'Synthetic Receiver', ' '), 'reason');
        $this->denies(fn () => $receipts->record($this->secretary, $project, $input, $this->future(), 5, 'pieces', 'Synthetic Receiver'), 'date');
        $this->denies(fn () => $receipts->record($this->secretary, $project, $input, $this->today, 0, 'pieces', 'Synthetic Receiver'), 'greater than zero');
        $this->denies(fn () => $receipts->record($this->secretary, $project, $input, $this->today, 5, 'kg', 'Synthetic Receiver'), 'unit');

        app(ProjectStatusTransitions::class)->suspend($this->admin, $project, 'Review', $this->today);
        $this->denies(fn () => $receipts->record($this->secretary, $project, $input, $this->today, 5, 'pieces', 'Synthetic Receiver'), 'current project status');
        self::assertFalse(DB::table('project_input_receipts')->where('input_id', $input->id)->exists());
    }

    public function test_used_receipt_cannot_be_corrected_and_its_stocking_balance_is_derived(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $site = $this->pin($project);
        $unit = app(Units::class)->create($this->fo, $project, $site, 'Stocked unit', 'Cage');
        $receipts = app(InputReceipts::class);
        $receipt = $receipts->record($this->secretary, $project, $input, $this->yesterday, 4800, 'pieces', 'Synthetic Receiver');
        $cycle = $this->cycle($project, $unit, 1, ProjectFundingSource::Saad, 3000);
        (new ProjectStocking)->forceFill([
            'project_id' => $project->id, 'cycle_id' => $cycle->id, 'input_id' => $input->id,
            'stocked_on' => $this->today, 'stocked_count' => 3000, 'quantity_used' => '3000.000', 'recorded_by' => $this->admin->id,
        ])->save();

        $balance = $receipts->balance($this->admin, $project, $input);
        self::assertSame('1800.000', $balance['available']);
        self::assertSame(ProjectStockingStatus::PartiallyStocked, $balance['stocking_status']);
        $this->denies(fn () => $receipts->correct($this->admin, $project, $input, $receipt,
            $this->today, 4000, 'pieces', 'Synthetic Receiver', 'Used receipt'), 'may have been used');
    }

    public function test_administrator_fallback_requires_a_reason_during_an_uncommitted_coverage_gap(): void
    {
        $project = $this->approve();
        $input = $this->input($project);
        $receipts = app(InputReceipts::class);
        $current = DB::table('field_assignments')->where('association_id', $this->association->id)->whereNull('ends_on');

        // An active association must have continuous coverage at commit.
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        $assignment = (array) $current->sole();
        $current->delete();
        $this->denies(fn () => $receipts->record($this->admin, $project, $input, $this->today, 5, 'pieces', 'Synthetic Receiver'), 'reason');
        $fallback = $receipts->record($this->admin, $project, $input, $this->today, 5, 'pieces', 'Synthetic Receiver', 'No assigned officer or available secretary');
        DB::table('field_assignments')->insert($assignment);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

        self::assertSame($this->admin->id, $fallback->recorded_by);
        self::assertSame('secretary', $fallback->covered_role->value);
    }

    public function test_pins_readiness_damage_and_units_keep_independent_state(): void
    {
        $project = $this->approve();
        $sites = app(Sites::class);
        $units = app(Units::class);
        $statuses = app(ProjectStatusTransitions::class);
        $this->denies(fn () => $sites->placePin($this->formerFo, $project, $this->barangay, 'Offsite', 123.95, 10.3));
        $this->denies(fn () => $sites->placePin($this->fo, $project, $this->barangay, 'Offsite', 125.0, 10.3), 'Cebu');
        $site = $this->pin($project);

        self::assertNull($site->refresh()->published_at);
        self::assertSame('SRID=4326;POINT(123.95 10.3)', DB::table('project_sites')->where('id', $site->id)
            ->selectRaw('extensions.ST_AsEWKT(geom) AS point')->value('point'));
        $sites->publish($this->fo, $project, $site, $this->today);
        self::assertSame($this->fo->id, $site->refresh()->verified_by);
        $sites->withdraw($this->fo, $project, $site);
        $this->denies(fn () => $sites->publish($this->admin, $project, $site, $this->future()), 'date');
        $sites->publish($this->admin, $project, $site, $this->today);
        self::assertSame($this->admin->id, $site->refresh()->verified_by);
        $sites->withdraw($this->admin, $project, $site);
        self::assertNull($site->refresh()->published_at);

        $this->denies(fn () => $sites->setReadiness($this->secretary, $project, $site, true, 0, 'Reviewed'));
        $this->denies(fn () => $sites->setReadiness($this->formerFo, $project, $site, true, 0, 'Reviewed'));
        $this->denies(fn () => $sites->setReadiness($this->fo, $project, $site, true, 0, ' '));
        $sites->setReadiness($this->fo, $project, $site, true, 0, 'Verified site');
        self::assertTrue($site->refresh()->production_ready);
        self::assertNull($project->refresh()->actual_start_date);

        $this->denies(fn () => $units->create($this->admin, $project, $site, 'Unit 1', 'Cage'));
        $this->denies(fn () => $units->create($this->fo, $project, $site, 'Unit 1', 'Pond'), 'unit type');
        $unit = $units->create($this->fo, $project, $site, 'Unit 1', 'Cage');
        $this->denies(fn () => $units->create($this->fo, $project, $site, 'unit 1', 'cage'), 'already has');

        $statuses->suspend($this->admin, $project, 'Damage review', $this->today);
        $issue = (new ProjectIssue)->forceFill([
            'project_id' => $project->id, 'site_id' => $site->id, 'category' => 'damage',
            'title' => 'Synthetic site damage', 'description' => 'Damage to site', 'incident_on' => $this->today,
            'recorded_by' => $this->fo->id,
        ]);
        $issue->save();
        $damage = $sites->flagDamage($this->fo, $project, $site, $issue, $this->today, 'Mooring failed');
        $this->denies(fn () => $units->inspect($this->fo, $project, $site, $unit, $this->today, 'Usable'), 'site damage');
        $this->denies(fn () => $sites->clearDamage($this->fo, $project, $site, $this->yesterday, 'Checked'), 'inspection');
        $this->denies(fn () => $sites->clearDamage($this->fo, $project, $site, $this->today, ' '), 'findings');
        $sites->clearDamage($this->admin, $project, $site, $this->today, 'Mooring inspected after replacement');
        self::assertSame($this->admin->id, $damage->refresh()->cleared_by);
        self::assertLessThan(60, abs($damage->cleared_at->getTimestamp() - now()->getTimestamp()));
        self::assertSame(ProjectStatus::Suspended, $project->refresh()->workflow_status);
        $units->inspect($this->fo, $project, $site, $unit, $this->today, 'Ready');
        self::assertSame(ProjectUnitStatus::Ready, $unit->refresh()->status);
        $units->retire($this->fo, $project, $site, $unit, $this->today, 'Removed');
        self::assertSame(ProjectUnitStatus::Inactive, $unit->refresh()->status);
        $this->denies(fn () => $units->inspect($this->fo, $project, $site, $unit, $this->today, 'Ready'), 'retired');
        self::assertSame(2, DB::table('project_unit_inspections')->where('unit_id', $unit->id)->count());
    }

    public function test_status_transitions_and_conditional_rules_and_review_eligibility(): void
    {
        $project = $this->approve();
        $statuses = app(ProjectStatusTransitions::class);
        $guard = app(ProjectStatusGuard::class);
        $sites = app(Sites::class);
        $site = $this->pin($project);
        $unit = app(Units::class)->create($this->fo, $project, $site, 'Unit 1', 'Cage');
        $this->denies(fn () => $statuses->suspend($this->fo, $project, 'Review', $this->today));
        $this->denies(fn () => $statuses->suspend($this->admin, $project, '', $this->today), 'reason');
        $this->denies(fn () => $statuses->suspend($this->admin, $project, 'Review', $this->future()), 'date');
        $expense = $this->makeExpense($project);
        $guard->ensure($this->admin, $project, 'finance', $expense);
        $this->denies(fn () => $guard->ensure($this->admin, $project, 'finance'));
        $guard->ensure($this->admin, $project, 'history');
        $statuses->suspend($this->admin, $project, 'Review', $this->today);
        $this->denies(fn () => $statuses->complete($this->admin, $project, 'Graduation', $this->today));
        $statuses->resume($this->admin, $project, 'Review complete', $this->today, reviewed: true);
        self::assertSame(ProjectStatus::NotStarted, $project->refresh()->workflow_status);

        $cycle = $this->cycle($project, $unit, 1, ProjectFundingSource::Saad, 5000);
        $project->recordImplementationStart($this->today, stocking: true);
        $statuses->suspend($this->admin, $project, 'Review', $this->today);
        $project->refresh();
        $guard->ensure($this->admin, $project, 'harvest_or_loss', $cycle);
        $this->denies(fn () => $guard->ensure($this->admin, $project, 'harvest_or_loss'));
        $statuses->resume($this->admin, $project, 'Cleared', $this->today, reviewed: true);
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        $this->denies(fn () => $statuses->complete($this->admin, $project, 'Graduation', $this->today), 'Growing');
        $cycle->forceFill(['status' => ProductionCycleStatus::Completed])->save();
        $this->denies(fn () => $statuses->complete($this->admin, $project, 'Graduation', $this->today), 'pending and returned financial entries and change requests');
        $expense->forceFill(['status' => 'verified', 'reviewed_by' => $this->fo->id, 'reviewed_at' => now()])->save();

        $own = $this->cycle($project, $unit, 2, ProjectFundingSource::Association, 3000);
        $own->forceFill(['status' => ProductionCycleStatus::Completed])->save();
        config(['project-workflow.graduation_thresholds.self_funded_share_percent' => 35]);
        self::assertSame(['self_funded_share_percent' => '37.50', 'eligible_for_review' => true], $statuses->eligibility($this->admin, $project));
        self::assertSame(ProjectStatus::Ongoing, $project->refresh()->workflow_status);
        $this->denies(fn () => $statuses->eligibility($this->otherSecretary, $project));

        $this->denies(fn () => $statuses->complete($this->admin, $project, 'Graduation', $this->today), 'BFAR');
        $statuses->complete($this->admin, $project, 'BFAR confirmed graduation', $this->today, bfarConfirmed: true);
        self::assertSame(ProjectStatus::Completed, $project->refresh()->workflow_status);
        self::assertSame($this->today, $project->end_date->toDateString());
        self::assertSame($this->admin->id, $project->closed_by);
        $this->denies(fn () => $sites->publish($this->admin, $project, $site, $this->today));
        $this->denies(fn () => $statuses->resume($this->admin, $project, 'Reopen', $this->today));
        self::assertSame('BFAR confirmed graduation', ProjectAuditLog::query()->where('record_id', $project->id)
            ->where('action', 'project_complete')->sole()->reason);
    }

    private function denies(callable $operation, string $message = ''): void
    {
        try {
            $operation();
        } catch (DomainRuleException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());

            return;
        }
        self::fail('Expected a domain rule violation.');
    }

    private function approve(): Project
    {
        return app(ApprovalImport::class)->import($this->fo, $this->association, $this->commodity, $this->pdf('a'), $this->review());
    }

    private function review(string $quantity = '5000'): array
    {
        return [
            'approved' => true, 'program_year' => 2026,
            'project_name' => str_starts_with($this->approvalFixtureId, 'phase4b2-') ? $this->approvalFixtureId : 'Synthetic cage project',
            'production_system' => 'Cage culture', 'production_unit' => 'kg',
            'lines' => [[
                'item' => 'Fingerlings', 'unit' => 'pieces', 'quantity' => $quantity,
                'source_allocation' => 'Allocation sheet, row 1', 'category' => ProjectInputCategory::StockingMaterial->value,
            ]],
        ];
    }

    private function pdf(string $marker): UploadedFile
    {
        $contents = file_get_contents(base_path('../docs/testing/alcantara-synthetic-project-approval.pdf'));

        // Keep replay bytes stable within the test without reusing retained document rows.
        return UploadedFile::fake()->createWithContent('approval.pdf', $contents."\n% synthetic approval {$this->approvalFixtureId} {$marker}\n");
    }

    private function legacyInstallation(Project $project, ProjectSite $site, string $start, ?string $end = null): void
    {
        foreach (array_filter([$start, $end]) as $index => $date) {
            (new ProjectInstallation)->forceFill([
                'project_id' => $project->id, 'site_id' => $site->id, 'recorded_by' => $this->secretary->id,
                'started_on' => $start, 'completed_on' => $index ? $end : null, 'event_on' => $date,
            ])->save();
        }
        if (! $project->actual_start_date || $project->actual_start_date->toDateString() > $start) {
            $project->forceFill(['actual_start_date' => $start])->save();
        }
    }

    private function pin(Project $project): ProjectSite
    {
        return app(Sites::class)->placePin($this->fo, $project, $this->barangay, 'Synthetic actual site', 123.95, 10.3);
    }

    private function input(Project $project): ProjectInput
    {
        return ProjectInput::query()->where('project_id', $project->id)->sole();
    }

    private function future(): string
    {
        return now('Asia/Manila')->addDay()->toDateString();
    }

    private function makeAssociation(int $slot): Association
    {
        $association = new Association;
        $association->forceFill([
            'name' => 'Synthetic association '.$slot, 'coverage_from' => $this->yesterday,
            'created_by' => $this->admin->id, 'barangay_id' => $this->barangay->id,
        ])->save();
        DB::table('field_assignments')->insert([
            ['id' => (string) Str::uuid7(), 'association_id' => $association->id, 'field_officer_id' => $this->formerFo->id,
                'capacity_slot' => $slot, 'starts_on' => $this->yesterday, 'ends_on' => $this->today],
            ['id' => (string) Str::uuid7(), 'association_id' => $association->id, 'field_officer_id' => $this->fo->id,
                'capacity_slot' => $slot, 'starts_on' => $this->today, 'ends_on' => null],
        ]);

        return $association;
    }

    private function assignOfficer(Association $association, User $user, string $startsOn, ?string $endsOn = null, string $position = 'secretary'): void
    {
        $membership = (string) Str::uuid7();
        DB::table('memberships')->insert([
            'id' => $membership, 'association_id' => $association->id, 'user_id' => $user->id,
            'first_name' => 'Synthetic', 'last_name' => 'Secretary', 'joined_on' => $startsOn,
        ]);
        DB::table('officer_terms')->insert([
            'id' => (string) Str::uuid7(), 'association_id' => $association->id, 'membership_id' => $membership,
            'position' => $position, 'starts_on' => $startsOn, 'ends_on' => $endsOn, 'appointed_by' => $this->admin->id,
        ]);
    }

    private function makeBarangay(bool $committedRace): Barangay
    {
        $province = DB::table('provinces')->where('psgc_code', '0702200000')->value('id');
        if ($province === null) {
            $region = DB::table('regions')->where('psgc_code', '0700000000')->value('id')
                ?? DB::table('regions')->insertGetId(['name' => 'Synthetic Region', 'psgc_code' => '0700000000']);
            $province = DB::table('provinces')->insertGetId([
                'region_id' => $region, 'name' => 'Synthetic Cebu', 'psgc_code' => '0702200000',
            ]);
        }
        $municipalityCode = $committedRace ? '0798'.random_int(100000, 999998) : '0799999990';
        $barangayCode = $committedRace ? $municipalityCode : '0799999991';
        $municipality = DB::table('municipalities')->insertGetId([
            'province_id' => $province, 'name' => 'Synthetic municipality', 'psgc_code' => $municipalityCode,
        ]);

        return Barangay::query()->create(['municipality_id' => $municipality, 'name' => 'Synthetic barangay', 'psgc_code' => $barangayCode]);
    }

    private function cycle(Project $project, ProjectUnit $unit, int $number, ProjectFundingSource $funding, int $count): ProjectProductionCycle
    {
        $cycle = new ProjectProductionCycle;
        $cycle->forceFill([
            'project_id' => $project->id, 'unit_id' => $unit->id, 'cycle_number' => $number,
            'commodity_id' => $project->commodity_id, 'production_system' => $project->production_system,
            'funding_source' => $funding, 'started_on' => $this->today, 'stocked_count' => $count,
            'status' => ProductionCycleStatus::Growing, 'recorded_by' => $this->admin->id,
        ])->save();

        return $cycle;
    }

    private function makeExpense(Project $project): ProjectExpense
    {
        $input = app(InputReceipts::class)->recordAdditional($this->secretary, $project, 'Preparation material',
            ProjectInputCategory::InstallationMaterial, 'kg', $this->today, 10, 'Synthetic Receiver')->input;
        $expense = new ProjectExpense;
        $expense->forceFill([
            'project_id' => $project->id, 'input_id' => $input->id, 'category' => 'preparation', 'incurred_on' => $this->today,
            'amount' => '25.00', 'recorded_by' => $this->admin->id,
        ])->save();

        return $expense;
    }
}
