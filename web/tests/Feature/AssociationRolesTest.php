<?php

namespace Tests\Feature;

use App\Mail\AccountMessage;
use App\Models\AccountRole;
use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\User;
use App\Services\AssociationOfficerService;
use App\Support\RosterIdentity;
use App\Support\UuidRecord;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\Support\AssociationEstablishmentTestCase;

class AssociationRolesTest extends AssociationEstablishmentTestCase
{
    public function test_forward_migration_backfills_existing_roster_rows_as_member(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The upgrade rehearsal uses transactional PostgreSQL DDL.');
        }

        $association = $this->existingAssociation(1);
        $handover = require database_path('migrations/2026_12_18_000003_support_atomic_officer_handover.php');
        $migration = require database_path('migrations/2026_12_18_000002_add_association_roles_to_memberships.php');
        $handover->down();
        $migration->down();
        $first = $this->insertMember($association);
        $second = $this->insertMember($association, ['first_name' => 'Second', 'position' => AssociationPosition::Treasurer->value]);

        $migration->up();
        $handover->up();

        foreach ([$first, $second, $this->insertMember($association, ['first_name' => 'New'])] as $id) {
            $member = Membership::query()->findOrFail($id);
            $this->assertSame(AssociationPosition::Member->value, $member->associationRole->code);
        }
        $this->assertDatabaseCount('association_roles', count(AssociationPosition::cases()));
        foreach (AssociationPosition::cases() as $position) {
            $this->assertDatabaseHas('association_roles', ['id' => $position->id(), 'code' => $position->value, 'label' => $position->label()]);
        }
    }

    public function test_valid_csv_import_assigns_officers_and_defaults_blank_positions_to_member(): void
    {
        $rows = $this->roster();
        $positions = ['  PrEsIDent  ', 'vice president', 'Secretary', 'treasurer', '   '];
        foreach ($positions as $index => $position) {
            $rows[$index]['position'] = $position;
        }

        $preview = $this->preview($rows);
        $this->submitRoster($preview['token'], $preview['approved'])->assertRedirectContains('/admin/associations/');

        foreach (AssociationPosition::cases() as $index => $position) {
            $this->assertDatabaseHas('memberships', [
                'first_name' => $rows[$index]['first_name'], 'association_role_id' => $position->id(), 'user_id' => null,
            ]);
        }
        $this->assertDatabaseCount('memberships', 15);
    }

    public function test_unknown_and_duplicate_positions_return_all_row_errors_if_fewer_than_fifteen_are_valid(): void
    {
        $rows = $this->roster(17);
        $rows[0]['position'] = 'Tresurer';
        $rows[1]['position'] = 'Vice President';
        $rows[2]['position'] = 'vice president';
        $preview = $this->preview($rows);

        $response = $this->postJson('/admin/associations', [
            'draft' => $preview['token'], 'selection' => $this->selectionPayload($preview['approved'], [], null),
        ])->assertUnprocessable()->assertJsonValidationErrors(['rows.2', 'rows.3', 'rows.4']);
        $errors = $response->json('errors');
        $this->assertStringContainsString("Row 2: Unknown position 'Tresurer'.", $errors['rows.2'][0]);
        $this->assertSame(['Row 3: Vice President is repeated in this file.'], $errors['rows.3']);
        $this->assertSame(['Row 4: Vice President is repeated in this file.'], $errors['rows.4']);
        $this->assertNothingEstablished();
    }

    public function test_initial_import_rechecks_an_active_officer_conflict_after_preview(): void
    {
        $association = $this->existingAssociation(1);
        $association->forceFill(['initial_roster_pending' => true])->save();
        $rows = $this->roster();
        $rows[0]['position'] = 'President';
        $preview = $this->actingAs($this->officer)->post(route('field-officer.associations.roster.preview', $association), [
            'members_csv' => $this->csv($rows),
        ])->assertOk();
        $this->insertMember($association, ['association_role_id' => AssociationPosition::President->id()]);

        $response = $this->postJson(route('field-officer.associations.roster.store', $association), [
            'draft' => $preview->viewData('draftToken'), 'selection' => $this->selectionPayload(range(2, 16), [], null),
        ])->assertUnprocessable()->assertJsonValidationErrors('rows.2');
        $this->assertSame(['Row 2: President already has a current or scheduled holder in this association.'], $response->json('errors')['rows.2']);
        $this->assertDatabaseCount('memberships', 1);
        $this->assertTrue($association->fresh()->initial_roster_pending);
    }

    public function test_database_rejects_a_second_active_president_without_application_validation(): void
    {
        $association = $this->existingAssociation(1);
        $president = ['association_role_id' => AssociationPosition::President->id()];
        $this->insertMember($association, $president);

        try {
            DB::transaction(fn () => $this->insertMember($association, $president + ['first_name' => 'Other']));
            $this->fail('The database accepted two active Presidents.');
        } catch (QueryException $exception) {
            $this->assertContains((string) $exception->getCode(), ['23000', '23505', '23P01']);
        }
        $this->assertDatabaseCount('memberships', 1);
    }

    public function test_otp_activation_uses_the_matched_roster_position_and_ignores_signup_positions(): void
    {
        Mail::fake();
        $association = $this->existingAssociation(1);
        $email = 'roster-member@example.test';
        $member = $this->insertMember($association, [
            'contact_email' => $email, 'association_role_id' => AssociationPosition::Treasurer->id(),
            'birth_date' => '1990-01-20',
            'identity_key' => RosterIdentity::key(['first_name' => 'Roster', 'last_name' => 'Person']),
        ]);
        $forgedRole = ['position' => AssociationPosition::President->value, 'association_role_id' => AssociationPosition::President->id()];
        $password = 'synthetic-password-123';

        $this->post(route('account.signup.store'), $forgedRole + [
            'association_id' => $association->id, 'first_name' => 'Roster', 'last_name' => 'Person', 'birth_date' => '1990-01-20',
        ])->assertRedirect(route('account.signup'));
        $this->post(route('account.signup.code.send'), $forgedRole + [
            'channel' => 'email', 'password' => $password, 'password_confirmation' => $password,
        ])->assertRedirect(route('account.signup'));
        $message = Mail::sent(AccountMessage::class)->sole();
        $this->assertSame(1, preg_match('/\b\d{6}\b/', $message->messageText, $match));
        $this->post(route('account.signup.code.verify'), $forgedRole + ['code' => $match[0]])->assertRedirect(route('member.index'));

        $user = User::query()->where('email', $email)->sole();
        $this->assertSame(AccountRole::AssociationMember, $user->role);
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => $user->id, 'association_role_id' => AssociationPosition::Treasurer->id()]);
        $gate = Gate::forUser($user);
        $this->assertTrue($gate->allows('act-as-association-officer', [$association->id, AssociationPosition::Treasurer->value]));
        $this->assertFalse($gate->allows('act-as-association-officer', [$association->id, AssociationPosition::President->value]));
    }

    public function test_position_endpoint_rejects_non_admins_and_audits_an_admin_change(): void
    {
        Log::spy();
        $association = $this->existingAssociation(1);
        $account = User::factory()->create();
        $member = $this->insertMember($association, ['user_id' => $account->id]);
        $route = route('admin.associations.president.update', $association);
        $payload = ['roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association), 'membership_id' => $member, 'position' => AssociationPosition::Secretary->value];

        $this->actingAs($this->officer)->patchJson($route, $payload)->assertForbidden();
        $this->actingAs($account)->patchJson($route, $payload)->assertForbidden();
        $this->assertDatabaseHas('memberships', ['id' => $member, 'association_role_id' => AssociationPosition::Member->id()]);
        $this->actingAs($this->admin)->patch($route, $payload)->assertRedirect(route('admin'));
        $this->assertDatabaseHas('memberships', ['id' => $member, 'association_role_id' => AssociationPosition::Secretary->id()]);
        Log::shouldHaveReceived('info')->with('Account access position_changed', [
            'user_id' => $account->id, 'association_id' => $association->id, 'membership_id' => $member,
            'actor_id' => $this->admin->id, 'previous_position' => AssociationPosition::Member->value,
            'position' => AssociationPosition::Secretary->value,
        ])->once();
    }

    private function insertMember(Association $association, array $attributes = []): string
    {
        return UuidRecord::insert(DB::table('memberships'), $attributes + [
            'association_id' => $association->id, 'first_name' => 'Roster', 'last_name' => 'Person', 'joined_on' => '2026-11-27',
        ]);
    }
}
