<?php

namespace Tests\Feature;

use App\Mail\AccountMessage;
use App\Models\User;
use Database\Seeders\CebuBarangaySeeder;
use Database\Seeders\CebuGeographySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\RefreshAssocMapDatabase;
use Tests\TestCase;

class FieldOfficerAccountTest extends TestCase
{
    use RefreshAssocMapDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Mail::fake();
    }

    public function test_resending_invalidates_the_old_invitation_and_acceptance_is_single_use(): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $this->actingAs($admin)->get(route('admin.invitations.index'))->assertOk();
        $this->post(route('admin.invitations.store'), ['email' => 'Officer@example.test'])->assertRedirect();
        $old = Mail::sent(AccountMessage::class)->sole()->link;
        $invitation = DB::table('field_officer_invitations')->sole();
        $this->assertSame(hash('sha256', basename($old)), $invitation->token_hash);
        $this->post(route('admin.invitations.resend', $invitation->id))->assertRedirect();
        $new = Mail::sent(AccountMessage::class)->last()->link;
        $this->assertNotSame($old, $new);
        $this->post('/logout');
        $this->get($old)->assertNotFound();
        $this->get($new)->assertOk()->assertSee('officer@example.test');
        $fields = ['first_name' => 'Test', 'last_name' => 'Officer', 'password' => 'local-password-123', 'password_confirmation' => 'local-password-123'];
        $this->post($new, $fields + ['email' => 'other@example.test', 'staff_role' => 'system_admin'])->assertRedirect(route('account.login'));
        $this->assertDatabaseHas('users', ['email' => 'officer@example.test', 'staff_role' => 'field_officer']);
        $this->post($new, $fields)->assertNotFound();
        $this->post(route('account.login.store'), ['email' => 'officer@example.test', 'password' => 'local-password-123'])->assertRedirect(route('field-officer.index'));
        $this->get(route('field-officer.index'))->assertOk()->assertSee('You have no current assignments.');
    }

    public function test_expired_or_revoked_links_and_duplicate_accounts_are_rejected(): void
    {
        $admin = User::factory()->create(['staff_role' => 'system_admin', 'email' => 'existing@example.test']);
        $this->actingAs($admin)->post(route('admin.invitations.store'), ['email' => 'EXISTING@example.test'])->assertSessionHasErrors('email');
        Mail::assertNothingSent();
        $this->post(route('admin.invitations.store'), ['email' => 'expired@example.test'])->assertRedirect();
        $link = Mail::sent(AccountMessage::class)->last()->link;
        $this->travel(49)->hours();
        $this->get($link)->assertNotFound();
        $id = DB::table('field_officer_invitations')->value('id');
        $this->post(route('admin.invitations.resend', $id))->assertRedirect();
        $new = Mail::sent(AccountMessage::class)->last()->link;
        $this->delete(route('admin.invitations.revoke', $id))->assertRedirect();
        $this->get($new)->assertNotFound();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_the_workspace_and_visit_form_only_open_currently_assigned_projects(): void
    {
        $this->seed([CebuGeographySeeder::class, CebuBarangaySeeder::class]);
        $admin = User::factory()->create(['staff_role' => 'system_admin']);
        $assigned = User::factory()->create(['staff_role' => 'field_officer']);
        $other = User::factory()->create(['staff_role' => 'field_officer']);
        $today = now('Asia/Manila')->toDateString();
        $barangay = DB::table('barangays')->orderBy('id')->value('id');
        $projects = [];
        foreach (['Assigned' => $assigned, 'Other' => $other] as $name => $officer) {
            $association = DB::table('associations')->insertGetId([
                'name' => "$name association", 'barangay_id' => $barangay, 'coverage_from' => $today, 'created_by' => $admin->id,
            ]);
            DB::table('field_assignments')->insert([
                'association_id' => $association, 'field_officer_id' => $officer->id, 'capacity_slot' => 1, 'starts_on' => $today,
            ]);
            $projects[$name] = DB::table('projects')->insertGetId([
                'association_id' => $association, 'project_code' => $name, 'project_name' => "$name project", 'created_by' => $admin->id,
            ]);
        }

        $this->get(route('field-officer.index'))->assertRedirect(route('account.login'));
        $this->post(route('account.login.store'), ['email' => $assigned->email, 'password' => 'password'])->assertRedirect(route('field-officer.index'));
        $this->get(route('field-officer.index'))->assertOk()->assertSee('Assigned association')->assertDontSee('Other association');
        $url = route('field-officer.projects.show', $projects['Assigned']);
        $this->get($url)->assertOk()->assertSee('Record a visit')->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('field-officer.projects.show', $projects['Other']))->assertNotFound();
        $visit = ['visit_type' => 'Regular', 'visit_date' => $today, 'observations' => 'Checked the cages.', 'recommendations' => 'Monitor next week.'];
        $this->post(route('field-officer.projects.visits.store', $projects['Other']), $visit)->assertNotFound();
        $this->post(route('field-officer.projects.visits.store', $projects['Assigned']), $visit)->assertRedirect($url);
        $this->assertDatabaseHas('project_monitoring_visits', ['project_id' => $projects['Assigned'], 'field_officer_id' => $assigned->id]);
    }
}
