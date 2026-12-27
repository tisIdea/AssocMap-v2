<?php

namespace Tests\Feature;

use App\Mail\AccountMessage;
use App\Models\AccountRole;
use App\Models\AssociationPosition;
use App\Models\Commodity;
use App\Models\ProjectProductionCycle;
use App\Models\User;
use App\Services\AssociationOfficerService;
use App\Services\Project\ApprovalImport;
use App\Services\Project\Sites;
use App\Services\Project\Units;
use App\Support\UuidRecord;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\AssociationTestCase;

class AccountAccessControlTest extends AssociationTestCase
{
    public function test_association_scope_and_position_are_enforced_on_existing_routes(): void
    {
        $assigned = $this->existingAssociation(1);
        $unassigned = $this->existingAssociation(2, User::factory()->create(['role' => AccountRole::FieldOfficer]));
        $this->actingAs($this->officer)->get(route('field-officer.associations.show', $assigned))->assertOk();
        $this->get(route('field-officer.associations.show', $unassigned))->assertForbidden();

        $member = User::factory()->create();
        $membership = UuidRecord::insert(DB::table('memberships'), [
            'user_id' => $member->id, 'association_id' => $assigned->id,
            'first_name' => 'Roster', 'last_name' => 'Member', 'joined_on' => '2026-11-27',
        ]);
        Storage::fake('local');
        $commodity = Commodity::create(['name' => 'Access '.Str::ulid()]);
        $pdf = UploadedFile::fake()->createWithContent('approval.pdf', "%PDF-1.4\n% ".Str::uuid()."\n%%EOF");
        $project = app(ApprovalImport::class)->import($this->officer, $assigned, $commodity, $pdf, [
            'approved' => true, 'program_year' => 2026, 'project_name' => 'Access test project',
            'production_system' => 'Cage culture', 'production_unit' => 'kg',
            'lines' => [[
                'item' => 'Net', 'quantity' => '1', 'unit' => 'piece',
                'source_allocation' => 'Allocation row 1', 'category' => 'installation_material',
            ]],
        ]);
        $input = $project->inputs()->sole();
        $site = app(Sites::class)->placePin($this->officer, $project, $this->barangayId, 'Access site', 123.95, 10.3);
        $unit = app(Units::class)->create($this->officer, $project, $site, 'Unit 1', 'Cage');
        $cycle = new ProjectProductionCycle;
        $cycle->forceFill([
            'project_id' => $project->id, 'unit_id' => $unit->id, 'cycle_number' => 1,
            'commodity_id' => $commodity->id, 'production_system' => $project->production_system,
            'funding_source' => 'association', 'started_on' => '2026-11-28', 'stocked_count' => 10,
            'status' => 'growing', 'recorded_by' => $this->admin->id,
        ])->save();
        $receiptPath = route('projects.inputs.receipts.store', [$project, $input]);
        $receipt = [
            'receiver_name' => 'Test Receiver', 'operation_key' => (string) Str::uuid(),
            'received_on' => '2026-11-28', 'quantity' => '1', 'unit' => 'piece',
        ];
        $harvestPath = route('projects.production.cycles.harvests.store', [$project, $cycle]);
        $harvest = ['harvest_date' => '2026-11-28', 'quantity' => '5', 'kind' => 'partial', 'operation_key' => (string) Str::uuid()];

        $this->actingAs($member)->get('/admin')->assertForbidden();
        $this->get(route('member.associations.show', $unassigned))->assertNotFound();
        $this->assertFalse($member->can('recordInput', $project));
        $this->postJson($receiptPath, $receipt)->assertNotFound();
        $this->assertDatabaseMissing('project_input_receipts', ['input_id' => $input->id]);
        $this->postJson($harvestPath, $harvest)->assertForbidden();
        $this->postJson(route('member.projects.receipts.submit', [$project, $input]), $receipt)->assertGone();
        $this->postJson(route('projects.production.harvests', $project), $harvest)->assertGone();

        $this->actingAs($this->admin)->patch(route('admin.associations.president.update', $assigned), [
            'roster_revision' => app(AssociationOfficerService::class)->rosterRevision($assigned),
            'membership_id' => $membership, 'position' => AssociationPosition::Secretary->value,
        ])->assertRedirect(route('admin'));
        $this->actingAs($member);
        $this->postJson($receiptPath, $receipt)->assertCreated();
        $this->assertDatabaseHas('project_input_receipts', ['input_id' => $input->id, 'recorded_by' => $member->id]);
        $this->postJson($harvestPath, $harvest)->assertUnprocessable();
        UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $assigned->id, 'first_name' => 'Current', 'last_name' => 'Treasurer',
            'joined_on' => '2026-11-27', 'association_role_id' => AssociationPosition::Treasurer->id(),
        ]);
        $this->postJson($harvestPath, $harvest)->assertForbidden();
    }

    public function test_security_events_record_only_allowed_audit_fields(): void
    {
        Mail::fake();
        Log::spy();
        $this->postJson('/login', ['email' => $this->admin->email, 'password' => 'bad-password'])->assertUnprocessable();
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])->assertRedirect('/admin');
        $this->post(route('admin.invitations.store'), ['email' => 'new-admin@example.test', 'role' => 'admin'])->assertRedirect();
        $invited = User::query()->where('email', 'new-admin@example.test')->sole();
        $this->assertDatabaseHas('users', ['id' => $invited->id, 'role' => 'admin', 'status' => 'invited']);
        $invitation = Mail::sent(AccountMessage::class, fn (AccountMessage $mail) => $mail->hasTo($invited->email))->sole()->link;
        $this->post('/logout')->assertRedirect('/login');

        $password = 'new-admin-password-123';
        $account = [
            'first_name' => 'New', 'last_name' => 'Admin', 'password' => $password, 'password_confirmation' => $password,
        ];
        $this->post($invitation, $account)->assertRedirect(route('account.login'));
        $this->post($invitation, $account)->assertNotFound();
        $this->post(route('account.password.request'), ['email' => $invited->email])->assertRedirect();
        $reset = Mail::sent(AccountMessage::class, fn (AccountMessage $mail) => $mail->heading === 'Reset your AssocMap password')->sole()->link;
        $this->post($reset, ['email' => $invited->email, 'password' => $password, 'password_confirmation' => $password])
            ->assertRedirect(route('account.login'));

        $invited->refresh()->forceFill(['role' => AccountRole::FieldOfficer])->save();
        $association = $this->existingAssociation(1);
        $id = UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association->id, 'first_name' => 'Roster', 'last_name' => 'Member', 'joined_on' => '2026-11-27',
        ]);
        $this->actingAs($this->admin)->patch(route('admin.associations.president.update', $association), ['roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association), 'membership_id' => $id])->assertRedirect(route('admin'));

        foreach (['login_failed', 'login', 'logout'] as $action) {
            Log::shouldHaveReceived('info')->with('Account access '.$action, ['user_id' => $this->admin->id])->once();
        }
        foreach (['invitation_accepted', 'password_reset_requested', 'password_reset'] as $action) {
            Log::shouldHaveReceived('info')->with('Account access '.$action, ['user_id' => $invited->id])->once();
        }
        Log::shouldHaveReceived('info')->with('Account access role_changed', [
            'user_id' => $invited->id, 'previous_role' => 'admin', 'role' => 'field_officer',
        ])->once();
        Log::shouldHaveReceived('info')->with('Account access position_changed', [
            'user_id' => null, 'association_id' => $association->id, 'membership_id' => $id,
            'actor_id' => $this->admin->id, 'previous_position' => 'member', 'position' => 'president',
        ])->once();
    }
}
