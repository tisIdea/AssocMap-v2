<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\User;
use App\Support\UuidRecord;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AssociationEstablishmentTestCase;
use Tests\Support\UuidFixtures;

class AssociationWorkspaceTest extends AssociationEstablishmentTestCase
{
    public function test_overview_and_staff_roster_share_account_and_position_data(): void
    {
        $association = $this->existingAssociation(1);
        $treasurer = $this->member($association, 'Elena', User::factory()->create());
        $member = $this->member($association, 'Marco');
        DB::table('memberships')->where('id', $treasurer)->update([
            'last_name' => 'Santos', 'suffix' => 'III', 'fishr_number' => 'TEST-FISHR-001',
            'association_role_id' => AssociationPosition::Treasurer->id(), 'association_role_set' => true,
        ]);

        $this->actingAs($this->admin)->get(route('admin.associations.show', [$association, 'member_search' => 'treasurer']))
            ->assertOk()
            ->assertViewHas('members', fn ($members) => $members->pluck('id')->all() === [$treasurer]
                && $members->first()->suffix === 'III' && $members->first()->fishr_number === 'TEST-FISHR-001')
            ->assertViewHas('roles', fn ($roles) => $roles->get($treasurer) === 'Treasurer')
            ->assertViewHas('accountStatuses', fn ($statuses) => $statuses->all() === [$treasurer => 'Activated']);

        $this->get(route('admin.associations.show', [$association, 'member_search' => 'member']))
            ->assertOk()->assertViewHas('members', fn ($members) => $members->pluck('id')->all() === [$member]);

        $this->actingAs($this->officer)->get(route('field-officer.associations.members.index', $association))
            ->assertOk()
            ->assertViewHas('roles', fn ($roles) => $roles->get($treasurer) === 'Treasurer')
            ->assertViewHas('accountStatuses', fn ($statuses) => $statuses->get($treasurer) === 'Activated'
                && $statuses->get($member) === 'Inactive');
    }

    public function test_staff_roster_filters_preserve_association_scope_and_membership_dates(): void
    {
        $association = $this->existingAssociation(1);
        $otherOfficer = User::factory()->create(['staff_role' => 'field_officer']);
        $other = $this->existingAssociation(1, $otherOfficer);
        $active = $this->member($association, 'Current');
        $ended = $this->member($association, 'Former');
        $this->member($other, 'Outside');

        DB::table('memberships')->where('id', $active)->update(['rsbsa_number' => '001234']);
        UuidFixtures::insert(DB::table('officer_terms'), [
            'association_id' => $association->id,
            'membership_id' => $active,
            'position' => 'president',
            'starts_on' => '2026-11-27',
            'appointed_by' => $this->admin->id,
        ]);
        DB::table('memberships')->where('id', $ended)->update([
            'joined_on' => '2026-10-15',
            'ended_on' => '2026-11-28',
        ]);

        $roster = route('field-officer.associations.members.index', $association);
        $this->actingAs($this->officer)->get($roster.'?q=001234&status=active&joined_this_month=1')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewHas('memberships', fn ($records) => $records->pluck('id')->all() === [$active])
            ->assertViewHas('association', fn (Association $record) => $record->active_memberships_count === 1
                && $record->ended_memberships_count === 1)
            ->assertViewHas('associations', fn ($options) => $options->pluck('id')->all() === [$association->id]);

        $this->get($roster.'?status=ended')->assertOk()
            ->assertViewHas('memberships', fn ($records) => $records->pluck('id')->all() === [$ended]);
        $this->get($roster.'?sort=role')->assertOk()
            ->assertViewHas('memberships', fn ($records) => $records->pluck('id')->all() === [$ended, $active]);
        $this->get($roster.'?sort=newest')->assertOk()
            ->assertViewHas('memberships', fn ($records) => $records->pluck('id')->all() === [$active, $ended]);
        $this->get($roster.'?association_id='.$other->id)->assertNotFound();

        $this->actingAs($this->admin)->get(route('admin.associations.members.index', [
            $association, 'association_id' => $other->id,
        ]))->assertRedirect(route('admin.associations.members.index', $other));
    }

    public function test_admin_hands_off_initial_roster_and_assigned_officer_imports_it_once(): void
    {
        Storage::fake('local');
        $association = $this->savePending([
            'registration_attachment' => UploadedFile::fake()->image('proof.png'),
        ]);
        $this->assertTrue($association->initial_roster_pending);
        $this->assertDatabaseCount('memberships', 0);
        Storage::disk('local')->assertExists($association->registrationReference->attachment_path);
        $this->get(route('admin.associations.show', $association))->assertOk()->assertSee('Roster pending');

        $overview = route('field-officer.associations.show', $association);
        $preview = route('field-officer.associations.roster.preview', $association);
        $store = route('field-officer.associations.roster.store', $association);
        $this->actingAs($this->officer)->get($overview)->assertOk()->assertSee('Import initial roster');
        $this->get(route('field-officer.associations.roster.create', $association))->assertOk();
        $this->from(route('field-officer.associations.roster.create', $association))
            ->post($preview, ['members_csv' => UploadedFile::fake()->create('roster.csv', 2049)])
            ->assertSessionHasErrors('members_csv');
        $short = $this->post($preview, ['members_csv' => $this->csv($this->roster(14))])->assertOk();
        $submission = ['draft' => $short->viewData('draftToken'), 'selection' => $this->selectionPayload(range(2, 15), [], null)];
        $this->post($store, $submission)->assertUnprocessable()->assertSee('At least 15');
        $this->assertTrue($association->fresh()->initial_roster_pending);
        $this->assertDatabaseCount('memberships', 0);

        $rows = $this->roster();
        $rows[0]['birth_date'] = '';
        $draft = $this->post($preview, ['members_csv' => $this->csv($rows)])->assertOk();
        $selection = $this->selectionPayload(range(2, 16), [], 2);
        $corrected = $this->post(route('field-officer.associations.roster.correct', $association), [
            'draft' => $draft->viewData('draftToken'), 'selection' => $selection,
            'correction_row' => 2, 'birth_date' => '1990-01-01',
        ])->assertOk();
        $submission = ['draft' => $corrected->viewData('draftToken'), 'selection' => $selection];
        $this->post($store, $submission)->assertRedirect($overview);
        $this->post($store, $submission)->assertConflict();
        $this->assertFalse($association->fresh()->initial_roster_pending);
        $this->assertDatabaseCount('memberships', 15);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('officer_terms', 0);
        $this->get($overview)->assertSee('Manage Member Roster')
            ->assertSee(route('field-officer.associations.members.index', $association));
    }

    public function test_pending_setup_rejects_invalid_details_without_partial_records(): void
    {
        $this->actingAs($this->admin)->from(route('admin.associations.create'))
            ->post(route('admin.associations.preview'), $this->pendingDetails(['municipality_id' => 9999, 'issuing_agency' => 'Invalid']))
            ->assertSessionHasErrors(['barangay_id', 'issuing_agency']);
        $this->assertNothingEstablished();
        $this->assertDatabaseCount('association_registration_references', 0);

        foreach (range(1, 4) as $slot) {
            $this->existingAssociation($slot);
        }
        $this->post(route('admin.associations.preview'), $this->pendingDetails())->assertSessionHasErrors('field_officer_id');
        $this->assertDatabaseCount('associations', 4);
        $this->assertDatabaseCount('field_assignments', 4);
        $this->assertDatabaseCount('memberships', 0);
    }

    public function test_pending_setup_rolls_back_when_registration_reference_is_already_taken(): void
    {
        $this->savePending();
        $this->post(route('admin.associations.preview'), $this->pendingDetails(['name' => 'Duplicate reference']))
            ->assertSessionHasErrors('registration_number');
        $this->assertDatabaseCount('associations', 1);
        $this->assertDatabaseCount('field_assignments', 1);
        $this->assertDatabaseCount('association_registration_references', 1);
        $this->assertDatabaseCount('memberships', 0);
    }

    public function test_scope_is_rechecked_after_preview_and_on_roster_edits(): void
    {
        $pending = $this->savePending();
        $newOfficer = User::factory()->create(['staff_role' => 'field_officer']);
        $another = $this->existingAssociation(2, $newOfficer);
        $legacy = $this->existingAssociation(3);
        $archived = $this->existingAssociation(4);
        DB::transaction(function () use ($archived): void {
            $archived->fieldAssignments()->update(['ends_on' => '2026-11-28']);
            $archived->archived_at = now('Asia/Manila');
            $archived->save();
        });
        $foreignMember = $this->member($another, 'Foreign');
        $localMember = $this->member($legacy, 'Local');
        $edit = route('field-officer.associations.members.update', [$legacy, $localMember]);

        $this->actingAs($this->officer)->get(route('field-officer.associations.roster.create', $legacy))->assertConflict();
        $this->get(route('field-officer.associations.show', $another))->assertForbidden();
        $this->get(route('field-officer.associations.show', $archived))->assertForbidden();
        $this->get(route('field-officer.associations.members.index', $archived))->assertNotFound();
        $this->travel(-2)->days();
        $this->get(route('field-officer.associations.show', $legacy))->assertForbidden();
        $this->travel(2)->days();
        $this->patch(route('field-officer.associations.members.update', [$legacy, $foreignMember]), ['contact_email' => 'test@example.test'])->assertNotFound();
        $this->patch($edit, ['contact_email' => 'invalid'])->assertSessionHasErrors('contact_email');
        $this->patch($edit, ['contact_email' => 'changed@example.test'])->assertRedirect();

        $draft = $this->post(route('field-officer.associations.roster.preview', $pending), [
            'members_csv' => $this->csv($this->roster()),
        ])->assertOk()->viewData('draftToken');
        $this->travelTo(now('Asia/Manila')->addDay());
        foreach ([$pending, $legacy] as $record) {
            $this->reassign($record, $newOfficer);
        }

        $this->post(route('field-officer.associations.roster.store', $pending), [
            'draft' => $draft, 'selection' => $this->selectionPayload(range(2, 16), [], null),
        ])->assertNotFound();
        $this->patch($edit, ['contact_email' => 'denied@example.test'])->assertNotFound();
        $this->assertDatabaseHas('memberships', ['id' => $localMember, 'contact_email' => 'changed@example.test']);
        $this->assertTrue($pending->fresh()->initial_roster_pending);
        $this->assertSame(0, $pending->memberships()->count());

        $inactive = User::factory()->create(['staff_role' => 'field_officer', 'is_active' => false]);
        $this->actingAs($inactive)->patch($edit, ['contact_email' => 'inactive@example.test'])->assertForbidden();
        $this->assertDatabaseHas('memberships', ['id' => $localMember, 'contact_email' => 'changed@example.test']);
        $this->actingAs($this->admin)->patch(route('admin.associations.members.update', [$legacy, $localMember]), [
            'contact_email' => 'admin-edit@example.test',
        ])->assertRedirect();
        $this->assertDatabaseHas('memberships', ['id' => $localMember, 'contact_email' => 'admin-edit@example.test']);
    }

    public function test_initial_roster_draft_cannot_be_reused_for_another_association_and_failed_commit_rolls_back(): void
    {
        $association = $this->savePending();
        $other = $this->existingAssociation(2);
        $other->initial_roster_pending = true;
        $other->save();
        $draft = $this->actingAs($this->officer)->post(route('field-officer.associations.roster.preview', $association), [
            'members_csv' => $this->csv($this->roster()),
        ])->assertOk()->viewData('draftToken');
        $submission = ['draft' => $draft, 'selection' => $this->selectionPayload(range(2, 16), [], null)];
        $this->post(route('field-officer.associations.roster.store', $other), $submission)
            ->assertRedirect(route('field-officer.associations.roster.create', $other))->assertSessionHasErrors('draft');

        DB::listen(function (QueryExecuted $query): void {
            if (str_starts_with($query->sql, 'update "associations" set "initial_roster_pending"')) {
                $this->assertDatabaseCount('memberships', 15);
                throw new \RuntimeException('Synthetic failure before roster commit.');
            }
        });
        $this->post(route('field-officer.associations.roster.store', $association), $submission)->assertInternalServerError();
        $this->assertDatabaseCount('memberships', 0);
        $this->assertTrue($association->fresh()->initial_roster_pending);
        $this->assertTrue($other->fresh()->initial_roster_pending);
    }

    public function test_assigned_officer_can_maintain_private_reference_and_loses_access_on_reassignment(): void
    {
        $disk = Storage::fake('local');
        $association = $this->existingAssociation(1);
        $overview = route('field-officer.associations.show', $association);
        $update = route('field-officer.associations.registration-reference.update', $association);
        $download = route('field-officer.associations.registration-reference.download', $association);
        $this->actingAs($this->officer)->get($overview)->assertOk()->assertSee('Add registration reference');
        $original = ['issuing_agency' => 'DOLE', 'registration_number' => 'OFFICER-01'];
        $this->patch($update, $original + [
            'registration_attachment' => UploadedFile::fake()->image('first.png'),
        ])->assertRedirect($overview);
        $reference = $association->registrationReference()->sole();
        $this->get($download)->assertDownload('registration-reference.png')->assertHeader('Cache-Control', 'no-store, private');
        $fields = ['issuing_agency' => 'CDA', 'registration_number' => 'OFFICER-02'];
        $this->patch($update, $fields)->assertRedirect($overview);
        $this->assertSame($reference->attachment_path, $reference->fresh()->attachment_path);
        $another = $this->existingAssociation(2);
        $this->from($overview)->patch(route('field-officer.associations.registration-reference.update', $another), $fields)
            ->assertSessionHasErrors('registration_number');
        $this->assertNull($another->registrationReference);
        $this->from($overview)->patch($update, $fields + ['registration_attachment' => UploadedFile::fake()->create('wrong.txt')])
            ->assertSessionHasErrors('registration_attachment');
        $disk->assertExists($reference->attachment_path);
        $this->patch($update, $fields + ['registration_attachment' => UploadedFile::fake()->image('replacement.png')])
            ->assertRedirect($overview);
        $replacement = $reference->fresh()->attachment_path;
        $disk->assertMissing($reference->attachment_path);
        $disk->assertExists($replacement);
        $this->patch($update, $fields + ['remove_attachment' => '1'])->assertRedirect($overview);
        $disk->assertMissing($replacement);
        $this->get($download)->assertNotFound();
        $this->assertDatabaseHas('association_registration_references', $fields + ['association_id' => $association->id, 'attachment_path' => null]);

        $outOfScope = User::factory()->create(['staff_role' => 'field_officer']);
        $this->actingAs($outOfScope)->get($download)->assertNotFound();
        $this->patch($update, $original)->assertNotFound();
        $member = User::factory()->create(['staff_role' => null]);
        $this->actingAs($member)->get($download)->assertForbidden();
        $this->patch($update, $original)->assertForbidden();
        $outOfScope->forceFill(['is_active' => false])->save();
        $this->actingAs($outOfScope)->get($download)->assertForbidden();
        $this->patch($update, $original)->assertRedirect(route('account.login'));
        $this->assertGuest('web');
        $this->actingAs($outOfScope)->patch($update, $original)->assertForbidden();
        $this->actingAs($this->officer);
        $this->travelTo(now('Asia/Manila')->addDay());
        $this->reassign($association, User::factory()->create(['staff_role' => 'field_officer']));
        $this->patch($update, ['issuing_agency' => 'SEC', 'registration_number' => 'DENIED'])->assertNotFound();
        $this->get($download)->assertNotFound();
    }

    public function test_replaceable_and_expired_drafts_and_nonstaff_import_are_rejected(): void
    {
        $association = $this->savePending();
        $preview = route('field-officer.associations.roster.preview', $association);
        $store = route('field-officer.associations.roster.store', $association);
        $upload = fn () => $this->post($preview, ['members_csv' => $this->csv($this->roster())])->assertOk()->viewData('draftToken');
        $selection = $this->selectionPayload(range(2, 16), [], null);

        $this->actingAs($this->officer);
        $first = $upload();
        $second = $upload();
        $this->post($store, ['draft' => $first, 'selection' => $selection])->assertSessionHasErrors('draft');
        $this->travel(31)->minutes();
        $this->post($store, ['draft' => $second, 'selection' => $selection])->assertSessionHasErrors('draft');

        $member = User::factory()->create(['staff_role' => null]);
        $this->actingAs($member)->post($store, ['draft' => $second, 'selection' => $selection])->assertForbidden();
        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('officer_terms', 0);
        $this->assertTrue($association->fresh()->initial_roster_pending);
    }

    public function test_members_and_officers_see_only_their_current_roster_projection(): void
    {
        $association = $this->existingAssociation(1);
        $another = $this->existingAssociation(2);
        $member = User::factory()->create(['staff_role' => null]);
        $officer = User::factory()->create(['staff_role' => null]);
        $this->member($association, 'Viewer', $member);
        $secretary = $this->member($association, 'Named', $officer);
        $former = $this->member($association, 'Former');
        DB::table('memberships')->where('id', $former)->update(['ended_on' => '2026-11-28']);
        UuidFixtures::insert(DB::table('officer_terms'), [
            'association_id' => $association->id, 'membership_id' => $secretary, 'position' => 'secretary',
            'starts_on' => '2026-11-27', 'appointed_by' => $this->admin->id,
        ]);
        UuidFixtures::insert(DB::table('officer_terms'), [
            'association_id' => $association->id, 'membership_id' => $secretary, 'position' => 'treasurer',
            'starts_on' => '2026-11-27', 'ends_on' => '2026-11-28', 'appointed_by' => $this->admin->id,
        ]);
        $roster = route('member.associations.roster', $association);

        foreach ([$member, $officer] as $actor) {
            $this->actingAs($actor)->get($roster)->assertOk()
                ->assertSee('Named Member')->assertSee('Secretary')
                ->assertDontSee('Former Member')->assertDontSee('Treasurer')->assertDontSee('private@example.test')->assertDontSee('Save member details');
            $this->get(route('member.associations.roster', $another))->assertNotFound();
            $this->patch(route('field-officer.associations.members.update', [$association, $secretary]), [])->assertForbidden();
        }
        $member->forceFill(['is_active' => false])->save();
        $this->actingAs($member)->get($roster)->assertForbidden();
    }

    private function savePending(array $overrides = []): Association
    {
        $response = $this->actingAs($this->admin)->post(route('admin.associations.preview'), $this->pendingDetails($overrides));
        $association = Association::query()->where('name', 'Pending Association')->sole();
        $response->assertRedirect(route('admin.associations.show', $association))->assertSessionHasNoErrors();

        return $association;
    }

    private function pendingDetails(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Pending Association', 'barangay_id' => $this->barangayId, 'field_officer_id' => $this->officer->id,
            'municipality_id' => DB::table('barangays')->where('id', $this->barangayId)->value('municipality_id'),
            'issuing_agency' => 'DOLE', 'registration_number' => 'PENDING-01', 'roster_setup' => 'defer',
        ];
    }

    private function member(Association $association, string $name, ?User $user = null): string
    {
        return UuidRecord::insert(DB::table('memberships'), [
            'association_id' => $association->id, 'user_id' => $user?->id, 'first_name' => $name, 'last_name' => 'Member',
            'contact_email' => 'private@example.test', 'joined_on' => '2026-11-27',
        ]);
    }

    private function reassign(Association $association, User $officer): void
    {
        DB::transaction(function () use ($association, $officer): void {
            $date = now('Asia/Manila')->toDateString();
            $assignment = $association->fieldAssignments()->firstOrFail();
            $assignment->ends_on = $date;
            $assignment->save();
            UuidFixtures::insert(DB::table('field_assignments'), [
                'association_id' => $association->id, 'field_officer_id' => $officer->id,
                'capacity_slot' => $assignment->capacity_slot, 'starts_on' => $date,
            ]);
        });
    }
}
