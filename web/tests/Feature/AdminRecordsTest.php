<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Models\User;
use Database\Seeders\CebuBarangaySeeder;
use Database\Seeders\CebuGeographySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\RefreshAssocMapDatabase;
use Tests\TestCase;

class AdminRecordsTest extends TestCase
{
    use RefreshAssocMapDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->admin = User::factory()->create(['staff_role' => 'system_admin']);
    }

    public function test_admin_record_routes_require_an_active_administrator(): void
    {
        $officer = User::factory()->create(['staff_role' => 'field_officer']);
        foreach (['/admin/areas', '/admin/areas/1', '/admin/associations', '/admin/associations/1', '/admin/projects', '/admin/projects/create', '/admin/projects/1'] as $url) {
            $this->get($url)->assertRedirect('/login')->assertHeader('Cache-Control', 'no-store, private');
            $this->actingAs($officer, 'web')->get($url)->assertForbidden();
        }
        $this->post('/admin/projects')->assertRedirect('/login');
        $this->actingAs($officer, 'web')->post('/admin/projects')->assertForbidden();
        $this->assertDatabaseCount('projects', 0);
    }

    public function test_areas_search_seeded_geography_and_filter_stored_coverage(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $alcantara = DB::table('municipalities')->where('name', 'Alcantara')->value('id');
        DB::table('municipalities')->where('id', $alcantara)->update(['is_active' => true]);
        $barangay = DB::table('barangays')->where('municipality_id', $alcantara)->orderBy('name')->value('name');

        $this->actingAs($this->admin, 'web')->get('/admin/areas?coverage=active&q='.rawurlencode(strtolower($barangay)))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee('Active')->assertSee('Alcantara')
            ->assertViewHas('municipalities', fn ($records) => $records->total() === 1 && $records->first()->id === $alcantara);
        $this->get('/admin/areas?coverage=inactive&q=badian')->assertOk()->assertSee('Badian')
            ->assertViewHas('municipalities', fn ($records) => $records->total() === 1 && ! $records->first()->is_active);
        $this->get('/admin/areas?coverage=inactive&q=alcantara')->assertOk()->assertSee('No municipalities match these filters.');
        $this->get('/admin/areas/'.$alcantara)->assertOk()->assertSee($barangay)->assertSee('Coverage Active');
    }

    public function test_association_register_uses_the_current_roster_and_links_to_existing_actions(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $association = $this->createAssociation('Coastal Growers', $this->barangayIn('Alcantara'));
        $archived = $this->createAssociation('Archived Growers', $this->barangayIn('Alcantara'), archived: true);
        $today = now('Asia/Manila')->toDateString();
        $yesterday = now('Asia/Manila')->subDay()->toDateString();
        $members = ['association_id' => $association, 'first_name' => 'Current', 'last_name' => 'President'];
        $president = DB::table('memberships')->insertGetId($members + ['joined_on' => $today]);
        DB::table('memberships')->insert(array_replace($members, ['first_name' => 'Former', 'joined_on' => $yesterday, 'ended_on' => $today]));
        DB::table('officer_terms')->insert([
            'association_id' => $association, 'membership_id' => $president, 'position' => 'president',
            'starts_on' => $today, 'appointed_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin, 'web')->get('/admin/associations?q=alcantara')->assertOk()
            ->assertSee('Coastal Growers')->assertSee('Assigned Officer')->assertSee('Current President')->assertDontSee('Archived Growers')
            ->assertSee(route('admin.associations.create'))->assertSee(route('admin.associations.show', $association));
        $record = $response->viewData('associations')->sole();
        $this->assertSame(1, $record->member_count);
        $this->assertTrue($record->barangay->relationLoaded('municipality'));
        $this->assertTrue($record->currentFieldAssignment->relationLoaded('officer'));
        $this->assertTrue($record->currentPresidentTerm->relationLoaded('membership'));

        $this->get('/admin/associations?q=Coastal')->assertOk()->assertSee('Coastal Growers');
        $this->get('/admin/associations/'.$archived)->assertNotFound();
        $this->get('/admin/associations/'.$association)->assertOk()
            ->assertSee(route('admin.associations.members.index', $association))
            ->assertSee(route('admin.associations.president.edit', $association));
        $this->get(route('admin.associations.members.index', $association))->assertOk()
            ->assertSee(route('admin.associations.members.edit', [$association, $president]));
    }

    public function test_admin_creates_and_reads_a_project_using_the_association_location(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $association = $this->createAssociation('Coastal Growers', $this->barangayIn('Alcantara'));
        $commodity = DB::table('commodities')->insertGetId(['name' => 'Milkfish']);
        $fixture = $this->approvalPdf();
        $fields = $this->projectFields($association) + [
            'commodity_id' => $commodity, 'start_date' => '2026-12-01', 'expected_end_date' => '2026-12-31',
            'target_units' => '12.50', 'unit_label' => 'cages', 'expected_income' => '10000.05',
            'expected_production' => '25.50', 'production_unit' => 'kg',
            'project_type' => 'Other', 'implementation_type' => 'Individual', 'implementation_status' => 'Completed',
            'created_by' => 999, 'approved_on' => '2026-12-01', 'approved_by' => 999,
            'approval_pdf' => new UploadedFile($fixture->getPathname(), 'approval.pdf', test: true),
            'approval_reference_number' => 'AQ-2026-001', 'approval_issue_date' => '2026-11-30',
        ];

        $this->actingAs($this->admin, 'web')->get('/admin/projects')->assertOk()->assertSee('No projects have been recorded yet.');
        $this->get('/admin/projects/create')->assertOk()->assertSee('name="_token"', false)->assertSee('Milkfish')
            ->assertSee('enctype="multipart/form-data"', false)->assertSee('name="approval_pdf"', false)
            ->assertDontSee('name="barangay_id"', false)->assertDontSee('name="target_beneficiaries"', false);
        $response = $this->post('/admin/projects', $fields)->assertSessionHasNoErrors();
        $project = Project::query()->sole();
        $response->assertRedirect(route('admin.projects.show', $project))->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($association, $project->association_id);
        $this->assertFalse(Schema::hasColumn('projects', 'barangay_id'));
        $this->assertFalse(Schema::hasColumn('projects', 'target_beneficiaries'));
        $this->assertSame('Alcantara', $project->association->barangay->municipality->name);
        $this->assertSame($commodity, $project->commodity_id);
        $this->assertSame('Aquaculture', $project->project_type);
        $this->assertSame('Collective', $project->implementation_type);
        $this->assertSame('Not Started', $project->implementation_status);
        // The approval PDF remains private; the audit records only the registered project identity.
        $this->assertDatabaseHas('audit_logs', ['event' => 'project.registered', 'outcome' => 'success', 'subject_id' => (string) $project->id, 'actor_id' => (string) $this->admin->id, 'new_values' => null]);
        $this->assertSame($this->admin->id, $project->created_by);
        $this->assertFalse(Schema::hasColumn('projects', 'approved_on'));
        $this->assertFalse(Schema::hasColumn('projects', 'approved_by'));
        $document = $project->approvalDocument;
        $this->assertSame('approval.pdf', $document->original_filename);
        $this->assertSame($this->admin->id, $document->uploaded_by);
        $this->assertSame($fields['approval_pdf']->getSize(), $document->size_bytes);
        $this->assertNotNull($document->uploaded_at);
        $this->assertSame('AQ-2026-001', $document->reference_number);
        $this->assertSame('2026-11-30', $document->issue_date->toDateString());
        $this->assertMatchesRegularExpression('/\Aproject-approvals\/[a-f0-9-]{36}\.pdf\z/', $document->storage_key);
        Storage::disk('local')->assertExists($document->storage_key);
        $this->get('/storage/'.$document->storage_key)->assertForbidden();
        $this->assertNull($project->target_units);
        $this->assertNull($project->expected_income);
        $this->assertNull($project->expected_production);
        $this->assertNull($project->expected_end_date);
        $this->assertSame('2026-12-01', $project->start_date->toDateString());
        $this->assertNull($project->production_system);
        $this->get(route('admin.projects.show', $project))->assertOk()->assertSee('Not Started')->assertSee('Association location')
            ->assertSee('Alcantara')->assertSee('Milkfish')->assertSee('AQ-2026-001')
            ->assertSee(route('admin.projects.approval.download', $project))->assertDontSee($document->storage_key);
        $this->get('/admin/projects?q='.$project->project_code)->assertOk()->assertSee('Cage culture')->assertSee('Association location')->assertSee('Not Started');
    }

    public function test_project_creation_validates_foreign_keys_and_generates_unique_immutable_codes(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $barangay = $this->barangayIn('Badian');
        $archived = $this->createAssociation('Archived Growers', $barangay, archived: true);
        $association = $this->createAssociation('Coastal Growers', $barangay);
        $this->actingAs($this->admin, 'web')->get('/admin/projects/create')->assertOk()->assertDontSee('Archived Growers');
        $this->from('/admin/projects/create')->post('/admin/projects', $this->projectFields($archived) + [
            'commodity_id' => 999999, 'start_date' => '2026-14-03', 'expected_end_date' => '2026-12-02',
            'target_units' => '1.555', 'expected_production' => '-1',
            'expected_income' => '1000000000000.00',
        ])->assertRedirect('/admin/projects/create')->assertSessionHasErrors([
            'association_id', 'commodity_id', 'start_date',
        ]);
        $this->assertDatabaseCount('projects', 0);
        $this->get('/admin/projects/create')->assertOk()->assertSee('The project was not saved.')->assertSee('id="start_date-error"', false)
            ->assertDontSee('name="project_code"', false)->assertDontSee('name="expected_end_date"', false)
            ->assertDontSee('name="target_units"', false);

        $fields = $this->projectFields($association) + ['expected_end_date' => '2026-12-31', 'approval_pdf' => $this->approvalPdf()];
        $this->post('/admin/projects', $fields)->assertSessionHasNoErrors()->assertRedirect();
        $project = Project::query()->sole();
        $this->assertNull($project->commodity_id);
        $this->assertNotSame($fields['project_code'], $project->project_code);
        $this->post('/admin/projects', $fields)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('projects', 2);
        $this->assertCount(2, Project::query()->distinct()->pluck('project_code'));
        $this->expectException(QueryException::class);
        Project::query()->whereKey($project->id)->update(['project_code' => 'CHANGED']);
    }

    public function test_project_approval_rejects_missing_oversized_spoofed_and_conflicting_uploads(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $association = $this->createAssociation('Coastal Growers', $this->barangayIn('Alcantara'));
        $fields = $this->projectFields($association);
        $fake = UploadedFile::fake()->createWithContent('text.txt', 'This file is plain text.');
        $spoofed = new UploadedFile($fake->getPathname(), 'approval.pdf', 'application/pdf', test: true);
        $oversized = $this->approvalPdf(10 * 1024 * 1024 + 1);

        $this->actingAs($this->admin, 'web')->from('/admin/projects/create');
        $this->post('/admin/projects', $fields)->assertSessionHasErrors('approval_pdf');
        $this->post('/admin/projects', $fields + ['approval_document_id' => 999999])->assertSessionHasErrors('approval_document_id');
        $this->post('/admin/projects', $fields + ['approval_pdf' => $oversized])->assertSessionHasErrors('approval_pdf');
        $this->post('/admin/projects', $fields + ['approval_pdf' => $spoofed])->assertSessionHasErrors('approval_pdf');
        $this->assertDatabaseCount('projects', 0);
        $this->assertDatabaseCount('project_approval_documents', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $maxBytes = 10 * 1024 * 1024;
        $this->post('/admin/projects', $fields + ['approval_pdf' => $this->approvalPdf($maxBytes)])->assertSessionHasNoErrors();
        $document = ProjectApprovalDocument::query()->sole();
        $this->assertSame($maxBytes, $document->size_bytes);
        $this->assertSame($maxBytes, Storage::disk('local')->size($document->storage_key));

        $this->post('/admin/projects', array_replace($fields, ['project_code' => 'AQ-002']) + [
            'approval_pdf' => $this->approvalPdf(), 'approval_document_id' => $document->id,
        ])->assertSessionHasErrors('approval_pdf');
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('project_approval_documents', 1);
        $this->assertSame([$document->storage_key], Storage::disk('local')->allFiles());
    }

    public function test_projects_share_one_private_document_and_only_active_administrators_can_download_it(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $barangay = $this->barangayIn('Alcantara');
        $fields = $this->projectFields($this->createAssociation('Coastal Growers', $barangay));
        $this->actingAs($this->admin, 'web')->post('/admin/projects', $fields + ['approval_pdf' => $this->approvalPdf()])
            ->assertSessionHasNoErrors();
        $project = Project::query()->sole();
        $document = $project->approvalDocument;
        $this->get('/admin/projects/create')->assertOk()->assertSee('approval.pdf');

        $otherAssociation = $this->createAssociation('Other Growers', $barangay);
        $this->post('/admin/projects', array_replace($fields, ['association_id' => $otherAssociation, 'project_code' => 'AQ-002']) + [
            'approval_document_id' => $document->id, 'approval_reference_number' => 'Leave existing metadata alone',
        ])->assertSessionHasNoErrors();
        $other = Project::query()->where('association_id', $otherAssociation)->sole();
        $this->assertSame($document->id, $other->approval_document_id);
        $this->assertNull($document->fresh()->reference_number);
        $this->assertDatabaseCount('project_approval_documents', 1);
        $this->assertSame([$document->storage_key], Storage::disk('local')->allFiles());

        foreach ([$project, $other] as $record) {
            $download = $this->get(route('admin.projects.approval.download', $record))->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('Content-Length', (string) $document->size_bytes)
                ->assertDownload('approval.pdf');
            $this->assertSame(Storage::disk('local')->get($document->storage_key), $download->streamedContent());
            $this->assertDatabaseHas('audit_logs', ['event' => 'project.approval_accessed', 'outcome' => 'success', 'subject_id' => (string) $record->id]);
        }
        // A local preview read must not create persistent audit history.
        config(['app.env' => 'local']);
        $this->withSession(['development_preview' => true])->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('http://localhost/admin/projects/'.$project->id.'/approval-document')->assertOk();
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'project.approval_accessed')->where('outcome', 'success')->count());
        config(['app.env' => 'testing']);
        $this->withSession(['development_preview' => false]);

        $legacyId = DB::table('projects')->insertGetId(array_replace($fields, ['project_code' => 'AQ-003']) + ['created_by' => $this->admin->id]);
        $this->get(route('admin.projects.show', $legacyId))->assertOk()->assertSee('No approval PDF is attached');
        $this->get(route('admin.projects.approval.download', $legacyId))->assertNotFound();

        $url = route('admin.projects.approval.download', $project);
        $this->app['auth']->guard('web')->logout();
        $this->get($url)->assertRedirect('/login');
        foreach ([['staff_role' => 'field_officer'], ['staff_role' => null], ['staff_role' => 'system_admin', 'is_active' => false]] as $attributes) {
            $this->actingAs(User::factory()->create($attributes), 'web')->get($url)->assertForbidden();
        }

        Storage::disk('local')->delete($document->storage_key);
        $this->actingAs($this->admin, 'web')->get($url)->assertNotFound();
        Storage::disk('local')->makeDirectory($document->storage_key);
        $this->get($url)->assertNotFound();
        $this->from('/admin/projects/create')->post('/admin/projects', array_replace($fields, ['project_code' => 'AQ-004']) + [
            'approval_document_id' => $document->id,
        ])->assertSessionHasErrors('approval_document_id');
        $this->assertDatabaseCount('projects', 3);
    }

    public function test_project_save_failure_removes_only_the_new_upload_and_rolls_back_its_document(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $fields = $this->projectFields($this->createAssociation('Coastal Growers', $this->barangayIn('Alcantara')));
        $this->actingAs($this->admin, 'web')->post('/admin/projects', $fields + ['approval_pdf' => $this->approvalPdf()])
            ->assertSessionHasNoErrors();
        $document = ProjectApprovalDocument::query()->sole();
        $fields['project_name'] = 'Simulated failure';

        Project::creating(function (Project $project): void {
            if ($project->project_name === 'Simulated failure') {
                throw ValidationException::withMessages(['project_name' => 'Simulated project save failure.']);
            }
        });

        $this->post('/admin/projects', $fields + ['approval_pdf' => $this->approvalPdf()])->assertSessionHasErrors('project_name');
        $this->post('/admin/projects', $fields + ['approval_document_id' => $document->id])->assertSessionHasErrors('project_name');
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('project_approval_documents', 1);
        $this->assertSame([$document->storage_key], Storage::disk('local')->allFiles());
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'project.registered')->where('outcome', 'success')->count());
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'project.registered')->where('outcome', 'failed')->count());
    }

    private function barangayIn(string $municipality): int
    {
        return DB::table('barangays')->where('municipality_id', DB::table('municipalities')
            ->select('id')->where('name', $municipality))->orderBy('id')->value('id');
    }

    private function createAssociation(string $name, int $barangay, bool $archived = false): int
    {
        $start = now('Asia/Manila')->subDay()->toDateString();
        $id = DB::table('associations')->insertGetId([
            'name' => $name, 'barangay_id' => $barangay, 'created_by' => $this->admin->id,
            'coverage_from' => $start, 'archived_at' => $archived ? now() : null,
        ]);
        $officer = User::factory()->create(['staff_role' => 'field_officer', 'first_name' => 'Assigned', 'last_name' => 'Officer']);
        DB::table('field_assignments')->insert([
            'association_id' => $id, 'field_officer_id' => $officer->id, 'capacity_slot' => 1, 'starts_on' => $start,
            'ends_on' => $archived ? now('Asia/Manila')->toDateString() : null,
        ]);

        return $id;
    }

    private function projectFields(int $association): array
    {
        return ['association_id' => $association, 'project_code' => 'AQ-001', 'project_name' => 'Cage culture'];
    }

    private function approvalPdf(int $bytes = 0): UploadedFile
    {
        $content = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
            ."2 0 obj\n<< /Type /Pages /Count 1 /Kids [3 0 R] >>\nendobj\n"
            ."3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] >>\nendobj\n"
            ."xref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n"
            ."trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n186\n%%EOF\n";

        return UploadedFile::fake()->createWithContent('approval.pdf', str_pad($content, $bytes));
    }
}
