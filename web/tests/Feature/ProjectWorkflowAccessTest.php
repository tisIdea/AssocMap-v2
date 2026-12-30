<?php

namespace Tests\Feature;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Project;
use App\Models\ProjectApprovalDocument;
use App\Models\ProjectHarvest;
use App\Models\ProjectInputReceipt;
use App\Models\ProjectPhoto;
use App\Models\User;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ProjectWorkflowAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDefaultConnection() !== 'sqlite') {
            $this->markTestSkipped('Run the read-only fixture with the guarded SQLite PHPUnit configuration.');
        }

        $this->travelTo(Carbon::parse('2026-12-20 12:00:00', 'Asia/Manila'));
        $pdo = DB::connection()->getPdo();
        DB::extend('sqlite', fn (array $config) => new class($pdo, ':memory:', '', $config) extends SQLiteConnection
        {
            // Supply synthetic tables to each real Eloquent SELECT without fixture writes or migrations.
            public function select($query, $bindings = [], $useReadPdo = true)
            {
                $fixture = <<<'SQL'
                    WITH associations(id, archived_at) AS (VALUES ('association-a', NULL), ('association-b', NULL)),
                    projects(id, association_id, archived_at, approval_document_id) AS (
                        VALUES ('project-a', 'association-a', NULL, 'shared-pdf'),
                            ('project-b', 'association-b', NULL, 'shared-pdf')
                    ),
                    field_assignments(association_id, field_officer_id, starts_on, ends_on) AS (
                        VALUES ('association-a', 'current-fo', '2026-12-20', NULL),
                            ('association-a', 'former-fo', '2026-11-01', '2026-12-20')
                    ),
                    roster(id, association_id, user_id, joined_on, ended_on, association_role_id,
                        association_role_set, association_role_starts_on, position) AS (
                        VALUES ('member-a', 'association-a', 'former-secretary', '2026-01-01', NULL, 3, 1, '2026-11-01', 'secretary'),
                            ('member-b', 'association-b', 'other-secretary', '2026-01-01', NULL, 3, 1, '2026-11-01', 'member'),
                            ('member-c', 'association-a', 'current-secretary', '2026-01-01', NULL, 3, 1, '2026-12-20', 'member'),
                            ('member-d', 'association-a', 'missing-term', '2026-01-01', NULL, 3, 1, '2026-11-01', 'secretary'),
                            ('member-e', 'association-a', 'treasurer', '2026-01-01', NULL, 4, 1, '2026-11-01', 'treasurer'),
                            ('member-f', 'association-a', 'president', '2026-01-01', NULL, 1, 1, '2026-11-01', 'president'),
                            ('member-g', 'association-a', 'vice-president', '2026-01-01', NULL, 2, 1, '2026-11-01', 'vice_president'),
                            ('member-h', 'association-a', 'legacy-secretary', '2026-01-01', NULL, 5, 0, NULL, 'secretary')
                    ),
                    memberships AS (
                        SELECT roster.*, NULL AS archived_on, NULL AS identity_key, NULL AS birth_date,
                            NULL AS fishr_number, NULL AS rsbsa_number FROM roster
                    ),
                    association_roles(id, code) AS (
                        VALUES (1, 'president'), (2, 'vice_president'), (3, 'secretary'), (4, 'treasurer'), (5, 'member')
                    ),
                    officer_terms(membership_id, association_id, position, starts_on, ends_on) AS (
                        VALUES ('member-a', 'association-a', 'secretary', '2026-11-01', '2026-12-20'),
                            ('member-b', 'association-b', 'secretary', '2026-11-01', NULL),
                            ('member-c', 'association-a', 'secretary', '2026-12-20', NULL),
                            ('member-e', 'association-a', 'treasurer', '2026-11-01', NULL),
                            ('member-f', 'association-a', 'president', '2026-11-01', NULL),
                            ('member-g', 'association-a', 'vice_president', '2026-11-01', NULL)
                    ),
                    project_approval_documents(id) AS (VALUES ('shared-pdf')),
                    project_inputs(id, project_id, approval_document_id) AS (
                        VALUES ('input-a', 'project-a', 'shared-pdf'), ('input-b', 'project-b', 'shared-pdf')
                    ),
                    project_input_receipts(id, input_id) AS (VALUES ('receipt-a', 'input-a'), ('receipt-b', 'input-b')),
                    project_photos(id, project_id) AS (VALUES ('photo-a', 'project-a')),
                    project_harvests(id, project_id) AS (VALUES ('harvest-a', 'project-a')),
                    project_harvest_sales(id, harvest_id) AS (VALUES ('sale-a', 'harvest-a')),
                    project_harvest_uses(id, harvest_id) AS (VALUES ('use-a', 'harvest-a'))
                    SQL;

                return parent::select($fixture."\n".$query, $bindings, $useReadPdo);
            }
        });
        DB::purge('sqlite');
    }

    public function test_officer_from_another_association_cannot_access_project_or_receipt(): void
    {
        $actor = $this->actor('other-secretary', AccountRole::AssociationMember);
        $project = $this->project();
        $project->forceFill(['id' => 'project-b', 'association_id' => 'association-b']);
        $receipt = (new ProjectInputReceipt)->newFromBuilder(['id' => 'receipt-a', 'input_id' => 'input-a']);
        $receipt->forceFill(['id' => 'receipt-b', 'input_id' => 'input-b']);

        $this->assertSame(['project-b'], Project::query()->visibleTo($actor)->pluck('id')->all());
        $this->assertSame(['receipt-b'], ProjectInputReceipt::query()->visibleTo($actor)->pluck('id')->all());
        $this->assertTrue(Gate::forUser($actor)->denies('view', $project));
        $this->assertTrue(Gate::forUser($actor)->denies('recordInput', $project));
        $this->assertTrue(Gate::forUser($actor)->denies('view', $receipt));
    }

    public function test_former_secretary_retains_member_scope_and_loses_secretary_permissions(): void
    {
        $former = $this->actor('former-secretary', AccountRole::AssociationMember);
        $current = $this->actor('current-secretary', AccountRole::AssociationMember);
        $project = $this->project();

        $this->assertSame(['project-a'], Project::query()->visibleTo($former)->pluck('id')->all());
        $this->assertSame([], ProjectInputReceipt::query()->visibleTo($former)->pluck('id')->all());
        $this->assertTrue(Gate::forUser($former)->allows('viewInputInventory', $project));
        $this->assertTrue(Gate::forUser($former)->allows('reportIssue', $project));
        $this->assertTrue(Gate::forUser($former)->denies('recordInput', $project));
        $this->assertTrue(Gate::forUser($current)->allows('recordInput', $project));
        $this->assertSame(['receipt-a'], ProjectInputReceipt::query()->visibleTo($current)->pluck('id')->all());
    }

    public function test_field_officer_loses_access_on_the_assignment_end_date(): void
    {
        $former = $this->actor('former-fo', AccountRole::FieldOfficer);
        $current = $this->actor('current-fo', AccountRole::FieldOfficer);
        $project = $this->project();

        $this->assertSame([], Project::query()->visibleTo($former)->pluck('id')->all());
        $this->assertTrue(Gate::forUser($former)->denies('inspectUnit', $project));
        $this->assertSame(['project-a'], Project::query()->visibleTo($current)->pluck('id')->all());
        $this->assertTrue(Gate::forUser($current)->allows('inspectUnit', $project));
    }

    public function test_unassigned_field_officer_cannot_see_projects_or_record_fallback_entries(): void
    {
        $actor = $this->actor('unassigned-fo', AccountRole::FieldOfficer);
        $project = $this->project();

        $this->assertSame([], Project::query()->visibleTo($actor)->pluck('id')->all());
        $this->assertTrue(Gate::forUser($actor)->denies('viewAny', Project::class));
        $this->assertTrue(Gate::forUser($actor)->denies('recordInput', $project));
        $this->assertTrue(Gate::forUser($actor)->denies('recordHarvest', $project));
    }

    public function test_secretary_title_without_a_current_term_grants_no_recording_access(): void
    {
        foreach (['missing-term', 'legacy-secretary'] as $id) {
            $actor = $this->actor($id, AccountRole::AssociationMember);

            $this->assertTrue(Gate::forUser($actor)->allows('reportIssue', $this->project()));
            $this->assertTrue(Gate::forUser($actor)->denies('recordInput', $this->project()));
            $this->assertSame([], ProjectInputReceipt::query()->visibleTo($actor)->pluck('id')->all());
        }
    }

    public function test_treasurer_cannot_record_secretary_inputs(): void
    {
        $actor = $this->actor('treasurer', AccountRole::AssociationMember);

        $this->assertTrue(Gate::forUser($actor)->allows('recordFinance', $this->project()));
        $this->assertTrue(Gate::forUser($actor)->denies('recordInput', $this->project()));
    }

    public function test_president_and_vice_president_cannot_record_inputs_or_finance(): void
    {
        foreach (['president', 'vice-president'] as $id) {
            $gate = Gate::forUser($this->actor($id, AccountRole::AssociationMember));

            $this->assertTrue($gate->allows('reportIssue', $this->project()));
            $this->assertTrue($gate->denies('recordInput', $this->project()));
            $this->assertTrue($gate->denies('recordFinance', $this->project()));
        }
    }

    public function test_admin_cannot_inspect_in_place_of_the_assigned_field_officer(): void
    {
        $gate = Gate::forUser($this->actor('admin', AccountRole::Admin));

        $this->assertTrue($gate->allows('publishSite', $this->project()));
        $this->assertTrue($gate->denies('inspectUnit', $this->project()));
    }

    public function test_unrecognized_roles_get_no_projects_child_records_or_approval_documents(): void
    {
        $actor = $this->actor('unknown', AccountRole::AssociationMember);
        $actor->setRawAttributes([...$actor->getAttributes(), 'role' => 'unknown']);

        $this->assertTrue(Gate::forUser($actor)->denies('viewAny', Project::class));
        $this->assertSame([], ProjectInputReceipt::query()->visibleTo($actor)->pluck('id')->all());
        $this->assertSame([], ProjectApprovalDocument::query()->visibleTo($actor)->pluck('id')->all());
    }

    public function test_guest_cannot_access_project_photos(): void
    {
        $photo = '01934654-31ba-79cd-9ade-72e60b60a13f';
        $project = '01934654-31ba-79cd-9ade-72e60b60a140';

        $this->get("/application/project-photos/{$photo}")->assertNotFound();
        $this->getJson("/admin/projects/{$project}/photos/{$photo}")->assertUnauthorized();
        $this->assertTrue(Gate::denies('view', (new ProjectPhoto)->newFromBuilder(['id' => $photo])));
    }

    public function test_photo_policy_requires_current_staff_scope(): void
    {
        $photo = (new ProjectPhoto)->newFromBuilder(['id' => 'photo-a', 'project_id' => 'project-a']);
        $current = $this->actor('current-fo', AccountRole::FieldOfficer);
        $former = $this->actor('former-fo', AccountRole::FieldOfficer);
        $member = $this->actor('president', AccountRole::AssociationMember);

        $this->assertTrue(Gate::forUser($current)->allows('view', $photo));
        $this->assertTrue(Gate::forUser($former)->denies('view', $photo));
        $this->assertTrue(Gate::forUser($member)->denies('view', $photo));
    }

    public function test_shared_document_eager_load_stays_inside_the_field_officer_scope(): void
    {
        $officer = $this->actor('current-fo', AccountRole::FieldOfficer);
        $this->actingAs($officer);

        $document = ProjectApprovalDocument::query()->visibleTo($officer)
            ->with(['originalProjects', 'provisions'])->sole();

        $this->assertSame(['project-a'], $document->originalProjects->modelKeys());
        $this->assertSame(['input-a'], $document->provisions->modelKeys());
    }

    public function test_harvest_eager_load_hides_finance_from_non_treasurers(): void
    {
        $president = $this->actor('president', AccountRole::AssociationMember);
        $this->actingAs($president);

        $harvest = ProjectHarvest::query()->visibleTo($president)->with(['sales', 'uses'])->sole();
        $this->assertSame([], $harvest->sales->modelKeys());
        $this->assertSame([], $harvest->uses->modelKeys());

        $treasurer = $this->actor('treasurer', AccountRole::AssociationMember);
        $this->actingAs($treasurer);

        $harvest = ProjectHarvest::query()->visibleTo($treasurer)->with(['sales', 'uses'])->sole();
        $this->assertSame(['sale-a'], $harvest->sales->modelKeys());
        $this->assertSame(['use-a'], $harvest->uses->modelKeys());
    }

    private function project(): Project
    {
        return (new Project)->newFromBuilder(['id' => 'project-a', 'association_id' => 'association-a']);
    }

    private function actor(string $id, AccountRole $role): User
    {
        return (new User)->newFromBuilder([
            'id' => $id,
            'role' => $role->value,
            'status' => AccountStatus::Active->value,
            'email_verified_at' => '2026-01-01 00:00:00',
        ]);
    }
}
