<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Models\User;
use App\Support\UuidRecord;
use Database\Seeders\CebuBarangaySeeder;
use Database\Seeders\CebuGeographySeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\RefreshAssocMapDatabase;
use Tests\Support\UuidFixtures;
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
        $missing = (string) Str::uuid7();
        foreach (['/admin/areas', '/admin/areas/1', '/admin/associations', "/admin/associations/$missing", '/admin/projects', '/admin/projects/create', "/admin/projects/$missing"] as $url) {
            $this->get($url)->assertRedirect('/login')->assertHeader('Cache-Control', 'no-store, private');
            $this->actingAs($officer, 'web')->get($url)->assertForbidden();
        }
        $this->post('/admin/projects')->assertRedirect('/login');
        $this->actingAs($officer, 'web')->post('/admin/projects')->assertForbidden();
        $this->assertDatabaseCount('projects', 0);
    }

    public function test_area_listing_defaults_to_municipalities_with_barangays_and_can_list_all(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);

        $this->actingAs($this->admin, 'web')->get('/admin/areas')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('With Barangays')->assertSee('All Municipalities')->assertSee('Add Barangay')
            ->assertViewHas('municipalities', fn ($records) => $records->pluck('name')->all() === ['Alcantara', 'Badian', 'Malabuyoc', 'Ronda']);
        $this->get('/admin/areas?municipalities=all')->assertOk()
            ->assertViewHas('municipalities', fn ($records) => $records->total() === 44)
            ->assertSee('Alcoy')->assertSee('municipalities=all&amp;page=2', false);
        $this->get('/admin/areas?q=alcoy')->assertOk()->assertSee('No municipalities match these filters.');
        $this->get('/admin/areas?municipalities=all&q=alcoy')->assertOk()
            ->assertViewHas('municipalities', fn ($records) => $records->total() === 1 && $records->first()->name === 'Alcoy');
        $this->get('/admin/areas?q=cabadiangan')->assertOk()
            ->assertViewHas('municipalities', fn ($records) => $records->total() === 1 && $records->first()->name === 'Alcantara');

        $filtered = $this->get('/admin/areas?q=A&municipalities=all&coverage=no-association')->assertOk();
        $records = $filtered->viewData('municipalities');
        $this->assertGreaterThan(15, $records->total());
        $this->get($records->nextPageUrl())->assertOk()
            ->assertViewHas('search', 'A')
            ->assertViewHas('coverage', 'no-association')
            ->assertViewHas('showAll', true)
            ->assertViewHas('municipalities', fn ($page) => $page->currentPage() === 2 && $page->total() === $records->total());
    }

    public function test_area_activity_uses_open_projects_and_counts_each_unarchived_association_once(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $active = $this->createAssociation('Active Growers', $this->barangayIn('Alcantara'));
        $this->createAssociation('New Growers', $this->barangayIn('Alcantara'));
        $ended = $this->createAssociation('Former Growers', $this->barangayIn('Badian'));
        $this->createAssociation('No Projects Yet', $this->barangayIn('Malabuyoc'));
        $archived = $this->createAssociation('Archived Growers', $this->barangayIn('Ronda'), archived: true);
        DB::table('municipalities')->whereIn('name', ['Badian', 'Ronda'])->update(['is_active' => true]);
        $projects = [
            ['A-1', $active, 'Ongoing', null],
            ['A-2', $active, 'Not Started', null],
            ['B-1', $ended, 'Completed', null],
            ['B-2', $ended, 'Cancelled', null],
            ['B-3', $ended, 'Ongoing', now()],
            ['R-1', $archived, 'Ongoing', null],
        ];
        UuidFixtures::insert(DB::table('projects'), array_map(fn (array $project) => [
            'project_code' => $project[0], 'association_id' => $project[1], 'implementation_status' => $project[2],
            'archived_at' => $project[3], 'project_name' => 'Cage culture '.$project[0], 'created_by' => $this->admin->id,
        ], $projects));

        DB::enableQueryLog();
        $response = $this->actingAs($this->admin, 'web')->get('/admin/areas');
        $activityQueries = collect(DB::getQueryLog())->filter(
            fn (array $query) => str_contains($query['query'], '"associations"') || str_contains($query['query'], '"projects"'),
        );
        DB::disableQueryLog();
        DB::flushQueryLog();

        $this->assertCount(1, $activityQueries);
        $response->assertOk()->assertSee('>Active</span>', false)->assertSee('>Inactive</span>', false)
            ->assertSee('>No Association</span>', false)->assertSee('class="admin-area-metric">2<span>associations</span>', false);
        $records = $response->viewData('municipalities')->getCollection()->keyBy('name');
        foreach ([
            'Alcantara' => ['active', 2], 'Badian' => ['inactive', 1],
            'Malabuyoc' => ['inactive', 1], 'Ronda' => ['no-association', 0],
        ] as $name => [$status, $count]) {
            $this->assertSame($status, $records[$name]->activityStatus());
            $this->assertSame($count, $records[$name]->associations_count);
        }

        $this->get('/admin')->assertOk()
            ->assertViewHas('coverage', fn ($coverage) => $coverage->get('active') === 1
                && $coverage->get('inactive') === 2 && $coverage->get('no-association') === 41)
            ->assertSee(route('admin.areas.index', ['municipalities' => 'all', 'coverage' => 'active']));
        $this->get('/admin/areas?municipalities=all&coverage=active')->assertOk()
            ->assertViewHas('municipalities', fn ($records) => $records->total() === 1 && $records->first()->name === 'Alcantara');
        $this->get('/admin/areas?municipalities=all&coverage=inactive')->assertOk()
            ->assertViewHas('municipalities', fn ($records) => $records->pluck('name')->all() === ['Badian', 'Malabuyoc']);
        $this->get('/admin/areas?municipalities=all&coverage=no-association')->assertOk()
            ->assertViewHas('municipalities', fn ($records) => $records->total() === 41);

        DB::table('projects')->where('project_code', 'A-1')->update(['implementation_status' => 'Completed']);
        $detail = route('admin.areas.show', $records['Alcantara']);
        $this->get($detail)->assertOk()->assertSee('Cabadiangan')->assertSee('>Active</span>', false);
        DB::table('projects')->where('project_code', 'A-2')->update(['implementation_status' => 'Suspended']);
        $this->get($detail)->assertOk()->assertSee('>Active</span>', false);
        DB::table('projects')->where('project_code', 'A-2')->update(['implementation_status' => 'Completed']);
        $this->get($detail)->assertOk()->assertSee('>Inactive</span>', false);
    }

    public function test_area_detail_counts_current_associations_across_barangay_pages(): void
    {
        $this->seed(CebuGeographySeeder::class);
        $municipality = DB::table('municipalities')->where('name', 'Alcoy')->value('id');
        $firstBarangay = null;
        foreach (range(1, 26) as $number) {
            $barangay = DB::table('barangays')->insertGetId([
                'municipality_id' => $municipality,
                'name' => sprintf('Test barangay %02d', $number),
                'psgc_code' => sprintf('070229%04d', $number),
            ]);
            $firstBarangay ??= $barangay;
        }

        $this->createAssociation('First page association', $firstBarangay);
        $this->createAssociation('Archived first page association', $firstBarangay, archived: true);
        $this->createAssociation('Second page association', $barangay);
        $detail = route('admin.areas.show', $municipality);

        DB::enableQueryLog();
        try {
            $firstPage = $this->actingAs($this->admin, 'web')->get($detail);
            $associationQueries = collect(DB::getQueryLog())->filter(
                fn (array $query) => str_contains($query['query'], '"associations"'),
            );
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(2, $associationQueries);
        $firstPage->assertOk()->assertSee('2 associations')
            ->assertViewHas('barangays', fn ($page) => $page->total() === 26
                && $page->first()->associations_count === 1 && $page->last()->associations_count === 0);
        $this->get($detail.'?page=2')->assertOk()->assertSee('2 associations')
            ->assertViewHas('barangays', fn ($page) => $page->sole()->name === 'Test barangay 26'
                && $page->sole()->associations_count === 1);
    }

    public function test_add_barangay_validates_municipality_and_psgc_and_rejects_duplicate_codes(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $alcoy = DB::table('municipalities')->where('name', 'Alcoy')->value('id');
        $province = DB::table('provinces')->insertGetId([
            'region_id' => DB::table('regions')->value('id'), 'name' => 'Other Province', 'psgc_code' => '0702300000',
        ]);
        $outsideCebu = DB::table('municipalities')->insertGetId([
            'province_id' => $province, 'name' => 'Other Municipality', 'psgc_code' => '0702301000',
        ]);
        $form = route('admin.areas.barangays.create', ['municipality_id' => $alcoy]);
        $store = '/admin/areas/barangays';
        $detail = route('admin.areas.show', $alcoy);
        $fields = ['municipality_id' => $alcoy, 'name' => 'Synthetic Barangay', 'psgc_code' => '0702202001'];
        $countBefore = DB::table('barangays')->count();

        $this->actingAs($this->admin, 'web')->get($detail)->assertOk()
            ->assertSee('No barangays are recorded for this municipality.')->assertSee($form);
        $this->get(route('admin.areas.show', $outsideCebu))->assertNotFound();
        $this->get(route('admin.areas.show', 999999))->assertNotFound();
        $this->get(route('admin.areas.barangays.create', ['municipality_id' => $outsideCebu]))
            ->assertOk()->assertViewHas('selectedMunicipality', fn ($selected) => $selected === null);
        $this->get($form)->assertOk()
            ->assertSee('name="_token"', false)->assertSee('Alcoy')->assertDontSee('Other Municipality')
            ->assertSee('value="'.$alcoy.'" selected', false)
            ->assertViewHas('municipalities', fn ($records) => $records->count() === 44);
        $this->from($form)->post($store)->assertRedirect($form)->assertSessionHasErrors(array_keys($fields));
        $this->from($form)->post($store, array_replace($fields, ['municipality_id' => 999999, 'psgc_code' => '702202001']))
            ->assertRedirect($form)->assertSessionHasErrors(['municipality_id', 'psgc_code']);
        $this->from($form)->post($store, array_replace($fields, ['municipality_id' => $outsideCebu, 'psgc_code' => 1234567890]))
            ->assertRedirect($form)->assertSessionHasErrors(['municipality_id', 'psgc_code']);
        $this->from($form)->post($store, array_replace($fields, ['name' => str_repeat('a', 256)]))
            ->assertRedirect($form)->assertSessionHasErrors('name');
        $this->assertDatabaseCount('barangays', $countBefore);

        $this->from($form)->post($store, $fields)->assertRedirect($detail)->assertSessionHasNoErrors();
        $this->get($detail)->assertOk()->assertSee('Barangay added.')->assertSee('>No association</span>', false)
            ->assertSee($fields['psgc_code']);
        $this->get('/admin/areas?q=alcoy')->assertOk()
            ->assertViewHas('municipalities', fn ($records) => $records->total() === 1 && $records->first()->name === 'Alcoy');
        $this->from($form)->post($store, array_replace($fields, [
            'municipality_id' => DB::table('municipalities')->where('name', 'Alcantara')->value('id'),
            'name' => 'Duplicate attempt',
        ]))->assertRedirect($form)->assertSessionHasErrors('psgc_code');
        $this->assertDatabaseCount('barangays', $countBefore + 1);
        $this->assertDatabaseHas('barangays', $fields);
        $this->assertSame($fields['psgc_code'], DB::table('barangays')->where('name', $fields['name'])->value('psgc_code'));
    }

    public function test_only_active_system_administrators_can_add_barangays(): void
    {
        $this->seed(CebuGeographySeeder::class);
        $municipality = DB::table('municipalities')->where('name', 'Alcoy')->value('id');
        $fields = ['municipality_id' => $municipality, 'name' => 'Synthetic Barangay', 'psgc_code' => '0702202001'];
        $form = '/admin/areas/barangays/create';
        $store = '/admin/areas/barangays';
        $protectedPages = ['/admin/areas', route('admin.areas.show', $municipality), $form];
        foreach ($protectedPages as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->post($store, $fields)->assertRedirect('/login');
        foreach ([
            User::factory()->create(['staff_role' => 'field_officer']),
            User::factory()->create(),
            User::factory()->create(['staff_role' => 'system_admin', 'is_active' => false]),
        ] as $user) {
            foreach ($protectedPages as $url) {
                $this->actingAs($user, 'web')->get($url)->assertForbidden();
            }
            $this->actingAs($user, 'web')->post($store, $fields)->assertForbidden();
        }
        $this->assertDatabaseCount('barangays', 0);
    }

    public function test_barangay_submission_requires_a_csrf_token(): void
    {
        $this->seed(CebuGeographySeeder::class);
        $municipality = DB::table('municipalities')->where('name', 'Alcoy')->value('id');
        $this->app->bind(ValidateCsrfToken::class, function ($app) {
            return new class($app, $app['encrypter']) extends ValidateCsrfToken
            {
                protected function runningUnitTests()
                {
                    return false;
                }
            };
        });

        $this->actingAs($this->admin, 'web')->post('/admin/areas/barangays', [
            'municipality_id' => $municipality, 'name' => 'Synthetic Barangay', 'psgc_code' => '0702202001',
        ])->assertStatus(419);
        $this->assertDatabaseCount('barangays', 0);
    }

    public function test_association_register_uses_the_current_roster_and_links_to_existing_actions(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $association = $this->createAssociation('Coastal Growers', $this->barangayIn('Alcantara'));
        $archived = $this->createAssociation('Archived Growers', $this->barangayIn('Alcantara'), archived: true);
        $today = now('Asia/Manila')->toDateString();
        $yesterday = now('Asia/Manila')->subDay()->toDateString();
        $members = ['association_id' => $association, 'first_name' => 'Current', 'last_name' => 'President'];
        $president = UuidRecord::insert(DB::table('memberships'), $members + ['joined_on' => $today]);
        UuidFixtures::insert(DB::table('memberships'), array_replace($members, ['first_name' => 'Former', 'joined_on' => $yesterday, 'ended_on' => $today]));
        UuidFixtures::insert(DB::table('officer_terms'), [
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

    public function test_association_overview_scopes_member_search_and_active_project_links(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $association = $this->createAssociation('Overview Association', $this->barangayIn('Alcantara'));
        $other = $this->createAssociation('Other Association', $this->barangayIn('Alcantara'));
        $today = now('Asia/Manila')->toDateString();
        $secretary = UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association, 'first_name' => 'Sample', 'last_name' => 'Member', 'joined_on' => $today,
        ]);
        UuidFixtures::insert(DB::table('memberships'), [
            'association_id' => $other, 'first_name' => 'Outside', 'last_name' => 'Secretary', 'joined_on' => $today,
        ]);
        UuidFixtures::insert(DB::table('officer_terms'), [
            'association_id' => $association, 'membership_id' => $secretary, 'position' => 'secretary',
            'starts_on' => $today, 'appointed_by' => $this->admin->id,
        ]);
        $project = ['created_by' => $this->admin->id, 'commodity_id' => $this->milkfish()];
        $active = UuidRecord::insert(DB::table('projects'), $project + [
            'association_id' => $association, 'project_code' => 'ACTIVE-OVERVIEW', 'project_name' => 'Active project', 'implementation_status' => 'Ongoing',
        ]);
        UuidFixtures::insert(DB::table('projects'), [
            $project + ['association_id' => $association, 'project_code' => 'ENDED-OVERVIEW', 'project_name' => 'Ended project', 'implementation_status' => 'Completed'],
            $project + ['association_id' => $other, 'project_code' => 'OUTSIDE-OVERVIEW', 'project_name' => 'Outside project', 'implementation_status' => 'Ongoing'],
        ]);
        $projectsUrl = route('admin.projects.index', ['association_id' => $association, 'attention' => 'active']);

        $this->actingAs($this->admin)
            ->get(route('admin.associations.show', [$association, 'member_search' => 'secret']))
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('members', fn ($members) => $members->pluck('id')->all() === [$secretary])
            ->assertViewHas('activeProjectCount', 1)->assertViewHas('commodities', fn ($commodities) => $commodities->all() === ['Milkfish'])
            ->assertSee($projectsUrl);
        $this->get($projectsUrl)->assertOk()
            ->assertViewHas('projects', fn ($projects) => $projects->pluck('id')->all() === [$active]);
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

        $this->actingAs($this->admin, 'web')->get('/admin/projects')->assertOk()
            ->assertSee('Register project')->assertDontSee('Project register');
        $this->get('/admin/projects/create')->assertOk()->assertSee('name="_token"', false)->assertSee('Milkfish')
            ->assertSee('enctype="multipart/form-data"', false)->assertSee('name="approval_pdf"', false)
            ->assertDontSee('name="barangay_id"', false)->assertDontSee('name="target_beneficiaries"', false);
        $response = $this->post('/admin/projects', $fields)->assertSessionHasNoErrors();
        $project = Project::query()->sole();
        $response->assertRedirect(route('projects.inputs', $project))->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($association, $project->association_id);
        $this->assertFalse(Schema::hasColumn('projects', 'barangay_id'));
        $this->assertFalse(Schema::hasColumn('projects', 'target_beneficiaries'));
        $this->assertSame('Alcantara', $project->association->barangay->municipality->name);
        $this->assertSame($commodity, $project->commodity_id);
        $this->assertSame('Aquaculture', $project->project_type);
        $this->assertSame('Collective', $project->implementation_type);
        $this->assertSame('Not Started', $project->implementation_status);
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
        $this->assertSame('2026-12-31', $project->expected_end_date->toDateString());
        $this->assertSame('2026-12-01', $project->start_date->toDateString());
        $this->assertSame('Floating cages', $project->production_system);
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
            ->assertDontSee('name="project_code"', false)->assertSee('name="expected_end_date"', false)
            ->assertDontSee('name="target_units"', false);

        $fields = $this->projectFields($association) + ['expected_end_date' => '2026-12-31', 'approval_pdf' => $this->approvalPdf()];
        $this->post('/admin/projects', $fields)->assertSessionHasErrors('commodity_id');
        $fields['commodity_id'] = $this->milkfish();
        $this->post('/admin/projects', $fields)->assertSessionHasNoErrors()->assertRedirect();
        $project = Project::query()->sole();
        $this->assertSame($fields['commodity_id'], $project->commodity_id);
        $this->assertNotSame($fields['project_code'], $project->project_code);
        $this->post('/admin/projects', array_replace($fields, ['project_name' => 'Second cage project']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('projects', 2);
        $this->assertCount(2, Project::query()->distinct()->pluck('project_code'));
        $this->expectException(QueryException::class);
        Project::query()->whereKey($project->id)->update(['project_code' => 'CHANGED']);
    }

    public function test_project_approval_rejects_missing_oversized_spoofed_and_conflicting_uploads(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $association = $this->createAssociation('Coastal Growers', $this->barangayIn('Alcantara'));
        $fields = $this->projectFields($association) + ['commodity_id' => $this->milkfish()];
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
        $fields = $this->projectFields($this->createAssociation('Coastal Growers', $barangay)) + ['commodity_id' => $this->milkfish()];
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
        }

        $legacyId = UuidRecord::insert(DB::table('projects'), array_replace($fields, ['project_code' => 'AQ-003', 'project_name' => 'Legacy project']) + ['created_by' => $this->admin->id]);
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
        $this->from('/admin/projects/create')->post('/admin/projects', array_replace($fields, ['project_code' => 'AQ-004', 'project_name' => 'PDF unavailable']) + [
            'approval_document_id' => $document->id,
        ])->assertSessionHasErrors('approval_document_id');
        $this->assertDatabaseCount('projects', 3);
    }

    public function test_project_save_failure_removes_only_the_new_upload_and_rolls_back_its_document(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $fields = $this->projectFields($this->createAssociation('Coastal Growers', $this->barangayIn('Alcantara'))) + ['commodity_id' => $this->milkfish()];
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
    }

    private function barangayIn(string $municipality): int
    {
        return DB::table('barangays')->where('municipality_id', DB::table('municipalities')
            ->select('id')->where('name', $municipality))->orderBy('id')->value('id');
    }

    private function createAssociation(string $name, int $barangay, bool $archived = false): string
    {
        $start = now('Asia/Manila')->subDay()->toDateString();
        $id = UuidRecord::insert(DB::table('associations'), [
            'name' => $name, 'barangay_id' => $barangay, 'created_by' => $this->admin->id,
            'coverage_from' => $start, 'archived_at' => $archived ? now() : null,
        ]);
        $officer = User::factory()->create(['staff_role' => 'field_officer', 'first_name' => 'Assigned', 'last_name' => 'Officer']);
        UuidFixtures::insert(DB::table('field_assignments'), [
            'association_id' => $id, 'field_officer_id' => $officer->id, 'capacity_slot' => 1, 'starts_on' => $start,
            'ends_on' => $archived ? now('Asia/Manila')->toDateString() : null,
        ]);

        return $id;
    }

    private function projectFields(string $association): array
    {
        return [
            'association_id' => $association, 'project_code' => 'AQ-001', 'project_name' => 'Cage culture', 'production_system' => 'Floating cages',
        ];
    }

    private function milkfish(): int
    {
        return DB::table('commodities')->where('name', 'Milkfish')->value('id')
            ?? DB::table('commodities')->insertGetId(['name' => 'Milkfish']);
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
