<?php

namespace Tests\ProjectPhase3A;

use App\Jobs\ExtractApprovalReview;
use App\Models\AccountRole;
use App\Models\Association;
use App\Models\Barangay;
use App\Models\Commodity;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Models\ProjectAuditLog;
use App\Models\ProjectStatus;
use App\Models\User;
use App\Services\Project\ApprovalReviews;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\TestCase;

final class ApprovalReviewHttpTest extends TestCase
{
    use DatabaseTransactions;

    private const URL = '/projects/approval-reviews';

    private const COASTAL = 'Coastal Fisherfolk Association';

    private const CORAL = 'Coral Reach Fishers Association';

    private User $admin;

    private User $officer;

    private User $otherOfficer;

    private Association $coastal;

    private Association $coral;

    private Barangay $barangay;

    private string $fixtureId;

    public function createApplication()
    {
        $required = [
            'DB_CONNECTION' => 'pgsql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '55433',
            'DB_DATABASE' => 'assocmap_phase1_test', 'DB_TEST_DATABASE_NAME' => 'assocmap_phase1_test',
            'DB_SSLMODE' => 'disable',
        ];
        foreach ($required as $key => $value) {
            if (getenv($key) !== $value || ($_SERVER[$key] ?? $value) !== $value || ($_ENV[$key] ?? $value) !== $value) {
                throw new RuntimeException("Phase 3A requires the disposable database setting {$key}.");
            }
        }
        $app = parent::createApplication();
        $config = $app['config']->get('database.connections.pgsql');
        if ($app['config']->get('database.default') !== 'pgsql' || [$config['host'], $config['port'], $config['database'], $config['sslmode']]
            !== ['127.0.0.1', '55433', 'assocmap_phase1_test', 'disable']) {
            throw new RuntimeException('Phase 3A resolved a non-disposable configuration.');
        }
        $target = $app['db']->selectOne('select current_database() as db, host(inet_server_addr()) as host, inet_server_port() as port, current_schema() as schema');
        if ([$target->db, $target->host, (int) $target->port, $target->schema] !== ['assocmap_phase1_test', '127.0.0.1', 55433, 'assocmap']) {
            throw new RuntimeException('Phase 3A connected to an unexpected PostgreSQL session.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false, 'queue.default' => 'sync']);
        $this->travelTo(now('Asia/Manila')->setDate(2026, 12, 20));
        Storage::fake('local');
        $this->fixtureId = (string) Str::uuid();
        $this->admin = User::factory()->create(['role' => AccountRole::Admin]);
        $this->officer = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        $this->otherOfficer = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        $region = DB::table('regions')->where('psgc_code', '0700000000')->value('id')
            ?? DB::table('regions')->insertGetId(['name' => 'Synthetic Region', 'psgc_code' => '0700000000']);
        $province = DB::table('provinces')->where('psgc_code', '0702200000')->value('id')
            ?? DB::table('provinces')->insertGetId(['region_id' => $region, 'name' => 'Synthetic Cebu', 'psgc_code' => '0702200000']);
        $code = '0799'.random_int(100000, 999998);
        $municipality = DB::table('municipalities')->insertGetId(['province_id' => $province, 'name' => 'Synthetic municipality', 'psgc_code' => $code]);
        $this->barangay = Barangay::query()->create(['municipality_id' => $municipality, 'name' => 'Synthetic barangay', 'psgc_code' => $code]);
        $this->coastal = $this->association(self::COASTAL, 'CFA', $this->officer);
        $this->coral = $this->association(self::CORAL, 'CRFA', $this->otherOfficer);
        Commodity::query()->firstOrCreate(['name' => 'Milkfish']);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
    }

    public function test_phase_5b_admin_and_assigned_officer_register_via_the_review_wizard(): void
    {
        $this->fakeLayout();
        foreach ([[$this->admin, $this->coastal, 'admin'], [$this->otherOfficer, $this->coral, 'field-officer']] as [$actor, $association, $workspace]) {
            $this->actingAs($actor)->get(route("$workspace.projects.create", ['association' => $association->id]))
                ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertSee('data-project-intake', false)->assertSee(route('projects.approval-reviews.store'))
                ->assertDontSee(route("$workspace.projects.approval.preview"));
            $id = $this->start($association)->assertAccepted()->assertJsonPath('status', 'ready')->json('id');
            $url = $this->selectionUrl($id, $association);
            if ($workspace === 'field-officer') {
                $this->getJson($url)->assertOk()->assertDontSee(self::COASTAL)->assertDontSee('storage_key');
                $this->getJson(self::URL.'/'.$id.'/document')->assertNotFound();
            }

            $payload = $this->payload($id, $association) + ['expected_project_id' => null];
            $this->getJson($url.'/match?'.http_build_query([
                'commodity' => $payload['commodity'], 'production_system' => $payload['production_system'],
            ]))->assertOk()->assertJsonPath('state', 'new')->assertJsonPath('project', null);
            $created = $this->postJson($url.'/confirm', $payload)->assertCreated()
                ->assertJsonPath('status', 'Not Started')->assertJsonPath('created', true)
                ->assertSessionHas('status', 'Approved project registered.');
            $project = Project::findOrFail($created->json('id'));
            $created->assertJsonPath('url', route("$workspace.projects.show", $project));
            $this->get($created->json('url'))->assertOk()->assertSee('Approved project registered.')
                ->assertSee('Not Started');
            $this->assertSame(1, $project->inputs()->count());
            $this->assertFalse($project->units()->exists());
            $this->assertFalse($project->cycles()->exists());
            $this->assertFalse($project->inputs()->firstOrFail()->receipts()->exists());
            $this->postJson($url.'/confirm', $payload)->assertUnprocessable()->assertJsonValidationErrors('approval');
            $this->assertSame(1, $project->inputs()->count());
        }
    }

    public function test_phase_5b_supplement_checks_its_target_and_preserves_project_identity(): void
    {
        $this->fakeLayout();
        $this->actingAs($this->officer);
        $first = $this->start($this->coastal)->assertAccepted()->json('id');
        $projectId = $this->postJson($this->selectionUrl($first).'/confirm', $this->payload($first))
            ->assertCreated()->json('id');
        $project = Project::findOrFail($projectId);
        $documentId = $project->approval_document_id;
        $this->get(route('field-officer.projects.show', $project))->assertOk()
            ->assertSee(route('field-officer.projects.create', ['project' => $projectId]));
        $this->get(route('field-officer.projects.create', ['project' => $projectId]))->assertOk()
            ->assertSee('Add approved provision');
        $this->getJson(self::URL.'/sources/'.$this->coastal->id)->assertOk()
            ->assertJsonPath('documents.0.id', $documentId)->assertDontSee('approval.pdf');
        $this->getJson(self::URL.'/sources/'.$this->coral->id)->assertNotFound();
        $this->post(self::URL, ['association_id' => $this->coastal->id, 'approval_document_id' => $documentId])
            ->assertAccepted();

        $next = $this->start($this->coastal, suffix: 'supplemental')->assertAccepted()->json('id');
        $url = $this->selectionUrl($next);
        $payload = $this->payload($next);
        $match = $url.'/match?'.http_build_query([
            'commodity' => $payload['commodity'], 'production_system' => $payload['production_system'],
        ]);
        $this->getJson($match)->assertOk()->assertJsonPath('state', 'append')->assertJsonPath('project.id', $projectId);
        $payload['lines'][0]['quantity'] = '1000';
        $payload['lines'][0]['source_reference'] = 'Signed supplemental schedule p. 2';
        $payload['lines'][0]['review_note'] = 'Verified the additional share for this association.';
        $this->postJson($url.'/confirm', $payload + ['expected_project_id' => Str::uuid()->toString()])
            ->assertUnprocessable()->assertJsonValidationErrors('approval');
        $this->postJson($url.'/confirm', $payload + ['expected_project_id' => $projectId])
            ->assertCreated()->assertJsonPath('id', $projectId)->assertJsonPath('created', false)
            ->assertSessionHas('status', 'Additional approved allocations recorded.');
        $this->assertSame($documentId, $project->fresh()->approval_document_id);
        $this->assertSame(2, $project->inputs()->count());
        $this->postJson($url.'/confirm', $payload + ['expected_project_id' => $projectId])
            ->assertUnprocessable()->assertJsonValidationErrors('approval');
        $this->assertSame(2, $project->inputs()->count());

        $project->forceFill(['workflow_status' => ProjectStatus::Suspended])->save();
        $this->getJson($match)->assertOk()->assertJsonPath('state', 'suspended');
        $this->get(route('field-officer.projects.create', ['project' => $projectId]))->assertNotFound();
        $this->postJson($url.'/confirm', $payload + ['expected_project_id' => $projectId])
            ->assertUnprocessable()->assertJsonValidationErrors('approval');
        $this->assertSame(2, $project->inputs()->count());
    }

    public function test_phase_5b_empty_catalog_and_unauthorized_registration(): void
    {
        Commodity::query()->whereIn('name', ['Milkfish', 'Tilapia', 'Seaweed'])->get()->each(
            fn (Commodity $commodity) => $commodity->update(['name' => 'Unavailable in test '.$commodity->id])
        );
        $this->actingAs($this->admin)->get(route('admin.projects.create'))->assertOk()
            ->assertSee('approved commodity catalog has no entries')->assertDontSee('data-project-intake', false);
        $unassigned = User::factory()->create(['role' => AccountRole::FieldOfficer]);
        $this->actingAs($unassigned)->get(route('field-officer.projects.create'))->assertOk()
            ->assertSee('current assignment')->assertDontSee('data-project-intake', false);
        $this->get(route('field-officer.projects.create', ['association' => $this->coastal->id]))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => AccountRole::AssociationMember]));
        $this->get(route('admin.projects.create'))->assertForbidden();
        $this->get(route('field-officer.projects.create'))->assertForbidden();
        $this->getJson(self::URL.'/sources/'.$this->coastal->id)->assertForbidden();
    }

    public function test_database_worker_processes_a_private_pdf_review(): void
    {
        $queue = 'pdf-review-'.Str::uuid();
        config(['queue.default' => 'database', 'queue.connections.database.queue' => $queue]);
        $this->fakeLayout();
        $this->actingAs($this->admin);
        $id = $this->start()->assertAccepted()->assertJsonPath('status', 'processing')->json('id');
        Process::assertNothingRan();
        $this->assertDatabaseHas('jobs', ['queue' => $queue]);
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => $queue, '--once' => true])->assertSuccessful();
        $this->assertDatabaseMissing('jobs', ['queue' => $queue]);
        $this->getJson(self::URL.'/'.$id)->assertOk()->assertJsonPath('status', 'ready');
        Process::assertRanTimes(fn () => true, 1);
        $this->assertNothingImported();
    }

    public function test_admin_can_upload_poll_review_and_download_privately(): void
    {
        Queue::fake();
        $this->fakeLayout();
        $this->actingAs($this->admin);
        $response = $this->start()->assertAccepted()->assertJsonPath('status', 'processing');
        $id = $response->json('id');
        $response->assertHeader('Location', route('projects.approval-reviews.show', $id));
        $this->getJson(self::URL.'/'.$id)->assertOk()->assertJsonPath('status', 'processing');
        $this->postJson($this->selectionUrl($id).'/confirm', $this->manualPayload())->assertConflict();
        Process::assertNothingRan();
        Queue::assertPushed(ExtractApprovalReview::class, 1);
        Queue::pushed(ExtractApprovalReview::class)->sole()->handle(app(ApprovalReviews::class));
        $this->getJson(self::URL.'/'.$id)->assertOk()->assertJsonPath('status', 'ready')->assertJsonFragment(['id' => $this->coral->id]);
        $this->getJson($this->selectionUrl($id))->assertOk()->assertJsonPath('selection.projects.0.lines.0.quantity', '8500.000');
        $download = $this->get(self::URL.'/'.$id.'/document')->assertDownload('approval.pdf')->assertHeader('Cache-Control', 'no-store, private');
        self::assertSame(hash_file('sha256', $this->sourcePath($id)), hash('sha256', $download->streamedContent()));
        $this->assertNothingImported();
        Process::assertRanTimes(fn () => true, 1);
    }

    public function test_officer_review_hides_other_beneficiaries_and_is_bound_to_actor_and_assignment(): void
    {
        $this->fakeLayout();
        $this->actingAs($this->officer);
        $id = $this->start()->assertAccepted()->json('id');
        $this->start($this->coral)->assertNotFound();
        $this->getJson(self::URL.'/'.$id)->assertOk()->assertJsonCount(1, 'associations')->assertDontSee(self::CORAL);
        $response = $this->getJson($this->selectionUrl($id))->assertOk()
            ->assertJsonPath('selection.projects.0.lines.0.quantity', '8500.000')->assertDontSee(self::CORAL);
        foreach (['7500.000', '8373300', 'storage_key', 'sha256', 'budget_lines'] as $private) {
            $response->assertDontSee($private);
        }
        $this->getJson($this->selectionUrl($id, $this->coral))->assertNotFound();
        $this->postJson($this->selectionUrl($id, $this->coral).'/confirm', $this->manualPayload())->assertNotFound();
        $this->get(self::URL.'/'.$id.'/document')->assertNotFound();
        $this->actingAs($this->otherOfficer)->start()->assertNotFound();
        $this->getJson($this->selectionUrl($id, $this->coral))->assertGone();
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
        DB::table('field_assignments')->where('association_id', $this->coastal->id)->update(['ends_on' => '2026-12-20']);
        $this->assign($this->coastal, $this->otherOfficer, 2, '2026-12-20');
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        $this->actingAs($this->officer)->getJson($this->selectionUrl($id))->assertNotFound();
        $this->postJson($this->selectionUrl($id).'/confirm', $this->manualPayload())->assertNotFound();
        $this->start()->assertNotFound();
    }

    public function test_guests_and_association_accounts_have_no_intake_access(): void
    {
        $id = (string) Str::uuid();
        $this->start()->assertUnauthorized();
        $this->getJson($this->selectionUrl($id))->assertUnauthorized();
        $this->postJson($this->selectionUrl($id).'/confirm', $this->manualPayload())->assertUnauthorized();
        $this->getJson(self::URL.'/'.$id.'/document')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => AccountRole::AssociationMember]));
        $this->start()->assertForbidden();
        $this->getJson($this->selectionUrl($id))->assertForbidden();
        $this->postJson($this->selectionUrl($id).'/confirm', $this->manualPayload())->assertForbidden();
        $this->getJson(self::URL.'/'.$id.'/document')->assertForbidden();
    }

    public function test_unassigned_registry_name_collision_blocks_a_suggestion(): void
    {
        $this->fakeLayout();
        $this->coral->forceFill(['name' => 'Coastal Fisherfolk Association.'])->save();
        $this->actingAs($this->officer);
        $id = $this->start()->assertAccepted()->json('id');
        $this->getJson(self::URL.'/'.$id)->assertOk()->assertJsonCount(1, 'associations')
            ->assertJsonPath('associations.0.match_status', 'ambiguous')->assertDontSee($this->coral->id);
        $this->getJson($this->selectionUrl($id))->assertOk()
            ->assertJsonPath('selection.association.match_status', 'ambiguous')
            ->assertJsonCount(0, 'selection.projects')->assertDontSee('8500.000');
        $this->postJson($this->selectionUrl($id).'/confirm', $this->manualPayload())->assertForbidden();
    }

    public function test_invalid_mime_extension_signature_and_oversize_never_write_or_extract(): void
    {
        Process::fake()->preventStrayProcesses();
        $this->actingAs($this->admin);
        foreach ([
            UploadedFile::fake()->createWithContent('fake.pdf', 'Not a PDF'),
            UploadedFile::fake()->createWithContent('later-header.pdf', "wrong\n%PDF-1.4\n%%EOF\n"),
            UploadedFile::fake()->createWithContent('wrong.txt', "%PDF-1.4\n%%EOF\n"),
            UploadedFile::fake()->createWithContent('too-large.pdf', "%PDF-1.4\n".str_repeat(' ', 10 * 1024 * 1024)),
        ] as $file) {
            $this->postJson(self::URL, ['association_id' => $this->coastal->id, 'approval_pdf' => $file])
                ->assertUnprocessable()->assertJsonValidationErrors('approval_pdf');
        }
        self::assertSame([], Storage::disk('local')->allFiles());
        Process::assertNothingRan();
    }

    public function test_private_storage_failure_is_recoverable_before_confirming(): void
    {
        $this->fakeLayout();
        $this->actingAs($this->admin);
        $disk = Storage::disk('local');
        $failed = Mockery::mock($disk);
        $failed->shouldReceive('putFileAs')->once()->andReturnFalse();
        Storage::set('local', $failed);
        $this->start()->assertServiceUnavailable();
        self::assertSame([], $disk->allFiles());
        Process::assertNothingRan();

        Storage::set('local', $disk);
        $id = $this->start()->assertAccepted()->json('id');
        $payload = $this->payload($id);
        $failed = Mockery::mock($disk);
        $failed->shouldReceive('fileExists')->once()->andReturnFalse();
        Storage::set('local', $failed);
        $this->postJson($this->selectionUrl($id).'/confirm', $payload)->assertServiceUnavailable();
        $this->assertNothingImported();
        Storage::set('local', $disk);
        $this->postJson($this->selectionUrl($id).'/confirm', $payload)->assertCreated();
        Process::assertRanTimes(fn () => true, 1);
    }

    public function test_missing_runtime_and_timeout_allow_retry_and_documented_admin_manual_entry(): void
    {
        Process::fake()->preventStrayProcesses();
        config(['project-workflow.approval_extraction.jar' => null]);
        $this->actingAs($this->officer);
        $officerReview = $this->start()->assertAccepted()->assertJsonPath('status', 'failed')
            ->assertJsonPath('warnings.0', 'runtime_unavailable')->json('id');
        $this->postJson($this->selectionUrl($officerReview).'/confirm', $this->manualPayload())->assertForbidden();
        Process::assertNothingRan();

        $this->fakeLayout('timeout');
        $this->actingAs($this->admin);
        $id = $this->start()->assertAccepted()->assertJsonPath('warnings.0', 'extraction_timed_out')->json('id');
        $this->fakeLayout();
        $this->postJson(self::URL.'/'.$id.'/retry')->assertAccepted()->assertJsonPath('status', 'ready');

        $this->fakeLayout('error');
        $id = $this->start(suffix: 'failed')->assertAccepted()->assertJsonPath('status', 'failed')
            ->assertJsonPath('warnings.0', 'pdf_unreadable')->assertDontSee('Synthetic converter diagnostic')->json('id');
        $this->postJson($this->selectionUrl($id).'/confirm', array_replace($this->manualPayload(), ['review_note' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('review_note');
        $project = $this->postJson($this->selectionUrl($id).'/confirm', $this->manualPayload())->assertCreated()->json('id');
        $audit = ProjectAuditLog::query()->where('project_id', $project)->sole();
        self::assertSame('Checked signed page 2 against the allocation summary.', $audit->new_values['project_review_note']);
        self::assertSame('Signed page 2, Coastal row', $audit->new_values['source_reference']);
    }

    public function test_unresolved_quantities_require_evidence_and_valid_units_and_unsupported_species_are_denied(): void
    {
        $this->fakeLayout('missing');
        $this->actingAs($this->admin);
        $id = $this->start()->assertAccepted()->json('id');
        $this->getJson($this->selectionUrl($id))->assertOk()->assertJsonPath('selection.projects.0.lines.0.status', 'unresolved');
        $payload = $this->payload($id);
        $this->postJson($this->selectionUrl($id).'/confirm', $payload)->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $payload['lines'][0]['quantity'] = '8500';
        $this->postJson($this->selectionUrl($id).'/confirm', $payload)->assertUnprocessable()->assertJsonValidationErrors('lines.0.source_reference');
        $payload['lines'][0]['source_reference'] = 'Signed annex p. 2, Coastal row';
        $payload['lines'][0]['review_note'] = 'Checked the signed individual allocation.';
        $payload['lines'][0]['unit'] = 'kg';
        $this->postJson($this->selectionUrl($id).'/confirm', $payload)->assertUnprocessable()->assertJsonValidationErrors('lines.0.unit');
        $payload['lines'][0]['unit'] = 'pcs';
        $this->postJson($this->selectionUrl($id).'/confirm', array_replace($payload, ['issue_date' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('issue_date');
        $this->postJson($this->selectionUrl($id).'/confirm', array_replace($payload, ['commodity' => 'Siganid']))
            ->assertUnprocessable()->assertJsonValidationErrors('commodity');
        $project = Project::findOrFail($this->postJson($this->selectionUrl($id).'/confirm', $payload)->assertCreated()->json('id'));
        self::assertStringContainsString('Schedule J', $project->inputs()->sole()->source_allocation);
        self::assertSame('8500.000', $project->inputs()->sole()->approved_quantity);

        $this->fakeLayout('unsupported');
        $unsupported = $this->start(suffix: 'unsupported')->assertAccepted()->json('id');
        $this->postJson($this->selectionUrl($unsupported).'/confirm', $this->manualPayload())
            ->assertUnprocessable()->assertJsonValidationErrors('commodity');
    }

    public function test_expiration_denies_confirmation_and_sweep_preserves_active_and_confirmed_sources(): void
    {
        $this->useDatabaseCache();
        $this->fakeLayout();
        $this->actingAs($this->admin);
        $expired = $this->start()->assertAccepted()->json('id');
        $expiredResult = 'project:approval-extraction:v1:'.hash_file('sha256', $this->sourcePath($expired));
        $prefix = Cache::getStore()->getPrefix();
        $otherKey = 'unrelated:'.$this->fixtureId;
        Cache::put($otherKey, 'outside approval cleanup', now()->addHour());
        $cached = DB::table('cache')->where('key', $prefix.$expiredResult)->value('value');
        self::assertNotNull($cached);
        self::assertStringNotContainsString(self::CORAL, $cached);
        $payload = $this->payload($expired);
        $confirmed = $this->start(suffix: 'confirmed')->assertAccepted()->json('id');
        $project = $this->postJson($this->selectionUrl($confirmed).'/confirm', $this->payload($confirmed))->assertCreated()->json('id');
        $this->travel(26)->hours();
        $active = $this->start(suffix: 'active')->assertAccepted()->json('id');
        foreach ([$expired, $confirmed, $active] as $id) {
            touch($this->sourcePath($id), now()->subHours(26)->timestamp);
        }
        $this->postJson($this->selectionUrl($expired).'/confirm', $payload)->assertGone();
        $this->artisan('projects:clean-approval-reviews')->assertSuccessful();
        self::assertFileDoesNotExist($this->sourcePath($expired));
        self::assertFileExists($this->sourcePath($confirmed));
        self::assertFileExists($this->sourcePath($active));
        self::assertFalse(DB::table('cache')->where('key', $prefix.$expiredResult)->exists());
        self::assertTrue(DB::table('cache')->where('key', $prefix.$otherKey)->exists());
        $this->get('/admin/projects/'.$project.'/approval-document')->assertDownload('approval.pdf');
    }

    public function test_actor_spoofing_source_scope_void_and_legacy_bypass(): void
    {
        $this->fakeLayout();
        $this->actingAs($this->officer);
        $id = $this->start(extra: ['actor_id' => $this->admin->id, 'uploaded_by' => $this->admin->id, 'storage_key' => 'private/path'])
            ->assertAccepted()->json('id');
        $payload = $this->payload($id) + [
            'association_id' => $this->coral->id, 'created_by' => $this->admin->id, 'recorded_by' => $this->admin->id,
            'reviewer_id' => $this->admin->id, 'actor_role' => 'admin', 'storage_key' => 'private/path',
        ];
        $unsubstantiated = $payload;
        $unsubstantiated['lines'][0]['quantity'] = '8501';
        $this->postJson($this->selectionUrl($id).'/confirm', $unsubstantiated)
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.source_reference');
        $this->assertNothingImported();
        $project = Project::findOrFail($this->postJson($this->selectionUrl($id).'/confirm', $payload)->assertCreated()->json('id'));
        $line = $project->inputs()->sole();
        self::assertSame($this->officer->id, $project->created_by);
        self::assertSame($this->coastal->id, $project->association_id);
        self::assertSame($this->officer->id, $line->recorded_by);
        self::assertSame($this->officer->id, $project->approvalDocument->uploaded_by);
        self::assertSame('field_officer', ProjectAuditLog::query()->where('project_id', $project->id)->sole()->actor_role);
        $this->get('/field-officer/projects/'.$project->id.'/approval-document')->assertNotFound();
        $voidUrl = '/projects/'.$project->id.'/allocations/'.$line->id.'/void';
        $reason = ['reason' => 'Duplicate beneficiary correction', 'event_on' => '2026-12-20'];
        $this->postJson($voidUrl, $reason)->assertForbidden();
        $documentId = $project->approvalDocument->id;
        $this->postJson(self::URL, ['association_id' => $this->coastal->id, 'approval_document_id' => $documentId])
            ->assertAccepted()->assertJsonPath('status', 'ready');
        $duplicateUpload = $this->postJson(self::URL, ['approval_pdf' => $this->pdf()])
            ->assertAccepted()->assertJsonPath('status', 'ready')->json('id');
        $this->postJson($this->selectionUrl($duplicateUpload).'/confirm', $payload)->assertUnprocessable();
        $this->actingAs($this->otherOfficer);
        foreach ([$documentId, (string) Str::uuid()] as $document) {
            $this->postJson(self::URL, ['association_id' => $this->coral->id, 'approval_document_id' => $document])->assertNotFound();
        }
        $this->actingAs($this->admin);
        $this->postJson($voidUrl, [])->assertUnprocessable()->assertJsonValidationErrors(['reason', 'event_on']);
        $this->postJson($voidUrl, $reason)->assertNoContent();
        $this->postJson($voidUrl, $reason)->assertUnprocessable();
        self::assertSame($this->admin->id, $line->refresh()->voided_by);

        foreach (['admin' => $this->admin, 'field-officer' => $this->officer] as $workspace => $actor) {
            $this->actingAs($actor);
            foreach (['projects', 'projects/approval-preview'] as $path) {
                $this->postJson('/'.$workspace.'/'.$path, $payload + ['approval_pdf' => $this->pdf()])
                    ->assertGone()->assertJsonMissingPath('fields');
            }
        }
        Process::assertRanTimes(fn () => true, 1);
    }

    public function test_database_and_audit_insert_failures_roll_back_and_allow_retry(): void
    {
        $this->fakeLayout();
        $this->actingAs($this->admin);
        $id = $this->start()->assertAccepted()->json('id');
        $payload = $this->payload($id);
        $failProject = true;
        $failAudit = true;
        Project::creating(function (Project $project) use (&$failProject): void {
            if ($failProject) {
                $project->commodity_id = 0;
            }
        });
        ProjectAuditLog::creating(function (ProjectAuditLog $audit) use (&$failAudit): void {
            if ($failAudit) {
                $audit->actor_id = (string) Str::uuid();
            }
        });
        $url = $this->selectionUrl($id).'/confirm';
        foreach (['project', 'audit'] as $failure) {
            $response = $this->postJson($url, $payload)->assertServerError()
                ->assertJsonPath('message', 'The approval request could not be completed.');
            $response->assertDontSee('SQLSTATE')->assertDontSee('project_audit_logs')->assertDontSee('storage_key');
            $this->assertNothingImported();
            self::assertFileExists($this->sourcePath($id));
            $this->getJson($this->selectionUrl($id))->assertOk()->assertJsonPath('status', 'ready');
            if ($failure === 'project') {
                $failProject = false;
            }
        }
        $failAudit = false;
        $this->postJson($url, $payload)->assertCreated();
    }

    public function test_independent_postgres_backend_contends_on_document_and_allocation_identity(): void
    {
        $this->fakeLayout();
        $this->actingAs($this->admin);
        $id = $this->start()->assertAccepted()->json('id');
        $payload = $this->payload($id);
        $project = Project::findOrFail($this->postJson($this->selectionUrl($id).'/confirm', $payload)->assertCreated()->json('id'));
        config(['database.connections.approval_competitor' => config('database.connections.pgsql')]);
        $other = DB::connection('approval_competitor');
        try {
            $target = $other->selectOne('select current_database() as db, host(inet_server_addr()) as host, inet_server_port() as port, pg_backend_pid() as pid');
            self::assertSame(['assocmap_phase1_test', '127.0.0.1', 55433], [$target->db, $target->host, $target->port]);
            self::assertNotSame(DB::selectOne('select pg_backend_pid() as pid')->pid, $target->pid);
            foreach ([
                ['project_approval_documents', $project->approvalDocument->getAttributes(), ['storage_key' => 'synthetic-competition.pdf'], 'project_approval_documents_sha256_unique'],
                ['project_inputs', $project->inputs()->sole()->getAttributes(), ['source_allocation' => 'Synthetic competing allocation'], 'project_inputs_allocation_fingerprint_unique'],
            ] as [$table, $row, $overrides, $index]) {
                try {
                    $other->transaction(function () use ($other, $table, $row, $overrides): void {
                        $other->statement("SET LOCAL lock_timeout = '300ms'");
                        $other->table($table)->insert(array_replace($row, $overrides, ['id' => (string) Str::uuid()]));
                    });
                    self::fail('The concurrent duplicate identity should block.');
                } catch (QueryException $exception) {
                    self::assertSame('55P03', $exception->errorInfo[0]);
                    self::assertStringContainsString($index, $exception->errorInfo[2]);
                }
            }
        } finally {
            DB::purge('approval_competitor');
        }
        $this->postJson($this->selectionUrl($id).'/confirm', $payload)->assertUnprocessable();
        self::assertSame(1, $project->inputs()->count());
        self::assertSame(1, ProjectAuditLog::query()->where('project_id', $project->id)->count());
    }

    public function test_real_cebu_pdf_imports_coastal_and_coral_independently_with_one_extraction(): void
    {
        $jar = getenv('APPROVAL_PDF_TEST_JAR');
        if (! $jar) {
            self::markTestSkipped('Set APPROVAL_PDF_TEST_JAR to run the real review integration.');
        }
        config([
            'project-workflow.approval_extraction.jar' => $jar,
            'project-workflow.approval_extraction.java' => getenv('APPROVAL_PDF_TEST_JAVA') ?: 'java',
        ]);
        $path = base_path('../docs/testing/AssocMap_Cebu_Project_Proposal_Synthetic.pdf');
        $hash = hash_file('sha256', $path);
        $queueName = 'approval-review-test-'.Str::uuid();
        config([
            'queue.default' => 'database',
            'queue.connections.database.connection' => 'pgsql',
            'queue.connections.database.queue' => $queueName,
        ]);
        $this->useDatabaseCache();
        $this->actingAs($this->admin);
        $id = $this->postJson(self::URL, [
            'approval_pdf' => new UploadedFile($path, 'Cebu proposal.pdf', 'application/pdf', null, true),
        ])->assertAccepted()->assertJsonPath('status', 'processing')->json('id');
        self::assertSame($hash, hash_file('sha256', $this->sourcePath($id)));
        $started = hrtime(true);
        $queue = Queue::connection('database');
        self::assertSame(1, $queue->size($queueName));
        $job = $queue->pop($queueName);
        self::assertNotNull($job);
        $job->fire();
        fwrite(STDERR, sprintf("\nReal approval review job: %.3f s\n", (hrtime(true) - $started) / 1e9));

        $selection = $this->getJson($this->selectionUrl($id))->assertOk()->assertJsonCount(1, 'selection.projects')->json('selection');
        self::assertSame(['A', 'B', 'D'], array_column($selection['projects'][0]['components'], 'id'));
        $payload = $this->payload($id);
        $coastal = Project::findOrFail($this->postJson($this->selectionUrl($id).'/confirm', $payload)
            ->assertCreated()->assertJsonPath('status', 'Not Started')->json('id'));
        self::assertSame('Milkfish culture in a modular HDPE cage', $coastal->project_name);
        self::assertSame($this->coastal->id, $coastal->association_id);
        self::assertSame('Milkfish', $coastal->commodity->name);
        self::assertSame('Cage culture', $coastal->production_system);
        self::assertSame('1.00', $coastal->target_units);
        self::assertNull($coastal->estimated_delivery_duration);
        self::assertNull($coastal->actual_start_date);
        $approval = $coastal->approvalDocument;
        self::assertSame('TEST-CEB-2026-001', $approval->reference_number);
        self::assertSame('2026-06-15', $approval->issue_date->toDateString());
        $lines = $coastal->inputs()->orderBy('id')->get();
        self::assertSame([
            '1.000', '8500.000', '8.000', '16.000', '29.000', '93.000',
            '45.000', '10.000', '10.000', '1.000', '8.000',
        ], $lines->pluck('approved_quantity')->all());
        self::assertSame(['unit', 'pcs', 'bags', 'bags', 'bags', 'bags', 'bags', 'boxes', 'boxes', 'unit', 'unit'], $lines->pluck('unit')->all());
        self::assertSame(array_fill(0, 11, 2026), $lines->pluck('program_year')->all());
        self::assertSame(array_fill(0, 11, 'saad'), $lines->map(fn ($line) => $line->funding_source->value)->all());
        self::assertSame('Schedule A (p. 2)', $lines[0]->source_allocation);
        self::assertSame('Schedule B (p. 6)', $lines[1]->source_allocation);
        self::assertSame('Schedule D (p. 6)', $lines[10]->source_allocation);
        $audit = ProjectAuditLog::query()->where('project_id', $coastal->id)->get();
        self::assertCount(11, $audit);
        self::assertSame(array_fill(0, 11, '6 months'), $audit->pluck('new_values.project_duration')->all());

        $this->getJson($this->selectionUrl($id, $this->coral))->assertOk()
            ->assertJsonPath('selection.projects.0.lines.1.quantity', '7500.000')->assertDontSee('8500.000');
        $coral = Project::findOrFail($this->postJson($this->selectionUrl($id, $this->coral).'/confirm', $this->payload($id, $this->coral))
            ->assertCreated()->json('id'));
        self::assertSame($this->coral->id, $coral->association_id);
        self::assertSame($approval->id, $coral->approval_document_id);
        self::assertSame('7500.000', $coral->inputs()->where('item', 'ilike', '%fingerlings%')->sole()->approved_quantity);
        self::assertSame(11, $coral->inputs()->count());
        self::assertSame(11, ProjectAuditLog::query()->where('project_id', $coral->id)->count());
        self::assertSame(1, ProjectApprovalDocument::query()->where('sha256', $hash)->count());
        $projects = [$coastal->id, $coral->id];
        foreach (['project_stockings', 'project_production_cycles', 'project_sites', 'project_units', 'project_expenses'] as $table) {
            self::assertFalse(DB::table($table)->whereIn('project_id', $projects)->exists(), $table);
        }
        self::assertFalse(DB::table('project_input_receipts')->whereIn('input_id',
            DB::table('project_inputs')->whereIn('project_id', $projects)->select('id'))->exists());
        self::assertFalse(DB::table('project_harvest_sales')->whereIn('harvest_id',
            DB::table('project_harvests')->whereIn('cycle_id',
                DB::table('project_production_cycles')->whereIn('project_id', $projects)->select('id'))->select('id'))->exists());
        $this->postJson($this->selectionUrl($id).'/confirm', $payload)->assertUnprocessable()->assertJsonValidationErrors('approval');
        $payload['production_system'] = 'Pond culture';
        $payload['review_note'] = 'Attempted replay with a changed production system.';
        $this->postJson($this->selectionUrl($id).'/confirm', $payload)->assertUnprocessable()->assertJsonValidationErrors('approval');
        self::assertSame(11, $coastal->inputs()->count());
        self::assertSame(11, ProjectAuditLog::query()->where('project_id', $coastal->id)->count());
        self::assertSame($hash, hash_file('sha256', $path));
        self::assertSame(0, $queue->size($queueName));
    }

    private function association(string $name, string $acronym, User $officer): Association
    {
        $association = (new Association)->forceFill([
            'name' => $name, 'acronym' => $acronym, 'coverage_from' => '2026-12-18',
            'created_by' => $this->admin->id, 'barangay_id' => $this->barangay->id,
        ]);
        $association->save();
        $this->assign($association, $officer, 1, '2026-12-18');

        return $association;
    }

    private function assign(Association $association, User $officer, int $slot, string $start): void
    {
        DB::table('field_assignments')->insert([
            'id' => (string) Str::uuid7(), 'association_id' => $association->id,
            'field_officer_id' => $officer->id, 'capacity_slot' => $slot, 'starts_on' => $start,
        ]);
    }

    private function start(?Association $association = null, string $suffix = '', array $extra = []): TestResponse
    {
        return $this->postJson(self::URL, [
            'association_id' => ($association ?? $this->coastal)->id, 'approval_pdf' => $this->pdf($suffix),
        ] + $extra);
    }

    private function pdf(string $suffix = ''): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('approval.pdf', "%PDF-1.4\n% {$this->fixtureId} {$suffix}\n%%EOF\n");
    }

    private function selectionUrl(string $id, ?Association $association = null): string
    {
        return self::URL.'/'.$id.'/associations/'.($association ?? $this->coastal)->id;
    }

    private function sourcePath(string $id): string
    {
        return Storage::disk('local')->path('project-approval-reviews/'.$id.'.pdf');
    }

    private function payload(string $id, ?Association $association = null): array
    {
        $selection = $this->getJson($this->selectionUrl($id, $association))->assertOk()->json('selection');
        $project = $selection['projects'][0];
        $document = $selection['document'];

        return [
            'bfar_approved' => true, 'reviewed' => true,
            'project_name' => $project['project_name'] ?? 'Verified milkfish intervention',
            'commodity' => $project['commodity'], 'production_system' => $project['production_system'],
            'project_duration' => $project['project_duration'] ?? '6 months',
            'target_units' => rtrim(rtrim($project['target_units'] ?? '1.000', '0'), '.'),
            'program_year' => $document['program_year'] ?? 2026, 'issue_date' => $document['issue_date'] ?? '2026-06-15',
            'reference_number' => $document['reference_number'], 'review_note' => 'Verified the project in the signed proposal.',
            'lines' => array_map(fn (array $line, int $index) => [
                'suggestion_index' => $index, 'item' => $line['item'], 'quantity' => $line['quantity'],
                'unit' => $line['unit'], 'category' => $line['category'],
            ], $project['lines'], array_keys($project['lines'])),
        ];
    }

    private function manualPayload(): array
    {
        return [
            'bfar_approved' => true, 'reviewed' => true,
            'project_name' => 'Verified Coastal Project', 'commodity' => 'Milkfish', 'production_system' => 'Cage culture',
            'target_units' => 1, 'project_duration' => '6 months', 'program_year' => 2026, 'issue_date' => '2026-06-15',
            'review_note' => 'Checked signed page 2 against the allocation summary.',
            'lines' => [[
                'item' => 'Milkfish fingerlings', 'unit' => 'pcs', 'category' => 'stocking_material', 'quantity' => 8500,
                'source_reference' => 'Signed page 2, Coastal row', 'review_note' => 'Verified individual share.',
            ]],
        ];
    }

    private function assertNothingImported(): void
    {
        self::assertFalse(Project::query()->where('association_id', $this->coastal->id)->exists());
        self::assertFalse(ProjectApprovalDocument::query()->where('uploaded_by', $this->admin->id)->exists());
    }

    private function useDatabaseCache(): void
    {
        config([
            'cache.default' => 'database',
            'cache.stores.database.connection' => 'pgsql',
            'cache.stores.database.lock_connection' => 'pgsql',
            'cache.stores.database.table' => 'cache',
            'cache.stores.database.lock_table' => 'cache_locks',
        ]);
    }

    private function fakeLayout(string $mode = 'ready'): void
    {
        config(['project-workflow.approval_extraction.java' => PHP_BINARY, 'project-workflow.approval_extraction.jar' => __FILE__]);
        Process::fake(function ($process) use ($mode) {
            if ($mode === 'timeout') {
                throw new ProcessTimedOutException(new SymfonyProcess($process->command), ProcessTimedOutException::TYPE_GENERAL);
            }
            if ($mode === 'error') {
                return Process::result(errorOutput: 'Synthetic converter diagnostic', exitCode: 1);
            }
            $species = $mode === 'unsupported' ? 'Siganid' : 'Milkfish';
            $quantity = $mode === 'missing' ? '' : '8500';
            $rows = [
                ['Association', 'Item Description', 'Quantity', 'Unit'],
                [self::COASTAL, 'Fingerlings', $quantity, 'pcs'],
                [self::CORAL, 'Fingerlings', '7500', 'pcs'],
            ];
            file_put_contents($process->path.'/source.json', json_encode([
                'number of pages' => 2,
                'kids' => [
                    $this->text('Issue Date: 2026-06-15'),
                    $this->text('Program Year: 2026'),
                    $this->text('IV. Budgetary Requirements: PHP 8,373,300.00'),
                    $this->text('XII. Breakdown of Beneficiaries per Project'),
                    $this->text("J. {$species} cage culture"),
                    $this->text('* '.self::COASTAL.' (CFA) .... – 1 unit'),
                    $this->text('* '.self::CORAL.' (CRFA) .... – 1 unit'),
                    ['type' => 'table', 'page number' => 2, 'number of columns' => 4, 'number of rows' => 3,
                        'rows' => array_map(fn (array $row) => ['type' => 'table row', 'cells' => array_map(
                            fn (string $content, int $index) => [
                                'type' => 'table cell', 'column number' => $index + 1, 'column span' => 1,
                                'row span' => 1, 'kids' => [$this->text($content)],
                            ],
                            $row, array_keys($row),
                        )], $rows)],
                ],
            ], JSON_THROW_ON_ERROR));

            return Process::result();
        })->preventStrayProcesses();
    }

    private function text(string $content): array
    {
        return ['type' => 'paragraph', 'page number' => 2, 'content' => $content];
    }
}
