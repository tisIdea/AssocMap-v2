<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\OfficerTerm;
use App\Models\User;
use App\Services\AssociationOfficerService;
use App\Support\UuidRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssociationTestCase;

class AssociationOfficerHandoverTest extends AssociationTestCase
{
    private const TODAY = '2026-11-28';

    public function test_replacing_a_president_moves_the_old_holder_to_member_and_audits_both(): void
    {
        $association = $this->existingAssociation(1);
        $outgoing = $this->rosterMember($association, AssociationPosition::President);
        $incoming = $this->rosterMember($association);

        $this->actingAs($this->admin)->patchJson(route('admin.associations.president.update', $association), [
            'roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association),
            'membership_id' => $incoming,
        ])->assertRedirect(route('admin'));

        $this->assertPosition($outgoing, AssociationPosition::Member);
        $this->assertPosition($incoming, AssociationPosition::President);
        $this->assertDatabaseHas('officer_terms', [
            'membership_id' => $outgoing, 'position' => AssociationPosition::President->value,
            'starts_on' => '2026-11-27', 'ends_on' => self::TODAY,
        ]);
        $this->assertCurrentTerm($incoming, AssociationPosition::President);
        $this->assertAudit($association, $outgoing, AssociationPosition::President, AssociationPosition::Member);
        $this->assertAudit($association, $incoming, AssociationPosition::Member, AssociationPosition::President);
        $this->assertDatabaseCount('association_position_audits', 2);
    }

    public function test_replacing_an_officer_can_give_the_outgoing_holder_the_incoming_holders_position(): void
    {
        $association = $this->existingAssociation(1);
        $outgoing = $this->rosterMember($association, AssociationPosition::President);
        $incoming = $this->rosterMember($association, AssociationPosition::Treasurer);

        $this->actingAs($this->admin)->patchJson(route('admin.associations.president.update', $association), [
            'roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association),
            'membership_id' => $incoming, 'outgoing_position' => AssociationPosition::Treasurer->value,
        ])->assertRedirect(route('admin'));

        $this->assertPosition($outgoing, AssociationPosition::Treasurer);
        $this->assertPosition($incoming, AssociationPosition::President);
        $this->assertCurrentTerm($outgoing, AssociationPosition::Treasurer);
        $this->assertCurrentTerm($incoming, AssociationPosition::President);
        $this->assertAudit($association, $outgoing, AssociationPosition::President, AssociationPosition::Treasurer);
        $this->assertAudit($association, $incoming, AssociationPosition::Treasurer, AssociationPosition::President);
        $this->assertDatabaseCount('association_position_audits', 2);
    }

    public function test_a_vacancy_can_be_filled_and_the_new_term_can_be_closed_on_its_start_date(): void
    {
        $association = $this->existingAssociation(1);
        $expired = $this->rosterMember($association, AssociationPosition::President);
        DB::table('memberships')->where('id', $expired)->update(['ended_on' => self::TODAY]);
        $first = $this->rosterMember($association);
        $second = $this->rosterMember($association);
        $route = route('admin.associations.president.update', $association);

        $this->actingAs($this->admin)->patchJson($route, ['roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association), 'membership_id' => $first])->assertRedirect(route('admin'));
        $this->assertCurrentTerm($first, AssociationPosition::President);
        $this->assertDatabaseCount('association_position_audits', 1);

        $this->patchJson($route, ['roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association), 'membership_id' => $second])->assertRedirect(route('admin'));
        $this->assertDatabaseHas('officer_terms', [
            'membership_id' => $first, 'position' => AssociationPosition::President->value,
            'starts_on' => self::TODAY, 'ends_on' => self::TODAY,
        ]);
        $this->assertCurrentTerm($second, AssociationPosition::President);
        $this->assertPosition($first, AssociationPosition::Member);
        $this->assertPosition($second, AssociationPosition::President);
        $this->assertDatabaseCount('association_position_audits', 3);
    }

    public function test_swapping_secretary_and_treasurer_exchanges_roles_and_writes_one_audit_each(): void
    {
        $association = $this->existingAssociation(1);
        $secretary = $this->rosterMember($association, AssociationPosition::Secretary);
        $treasurer = $this->rosterMember($association, AssociationPosition::Treasurer);

        $this->actingAs($this->admin)->patchJson(route('admin.associations.officers.swap', $association), [
            'roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association),
            'first_membership_id' => $secretary, 'second_membership_id' => $treasurer,
        ])->assertRedirect(route('admin'));

        $this->assertPosition($secretary, AssociationPosition::Treasurer);
        $this->assertPosition($treasurer, AssociationPosition::Secretary);
        $this->assertCurrentTerm($secretary, AssociationPosition::Treasurer);
        $this->assertCurrentTerm($treasurer, AssociationPosition::Secretary);
        $this->assertAudit($association, $secretary, AssociationPosition::Secretary, AssociationPosition::Treasurer);
        $this->assertAudit($association, $treasurer, AssociationPosition::Treasurer, AssociationPosition::Secretary);
        $this->assertDatabaseCount('association_position_audits', 2);
    }

    public function test_a_failure_after_the_first_swap_audit_rolls_back_both_memberships_terms_and_audits(): void
    {
        Log::spy();
        $association = $this->existingAssociation(1);
        $secretary = $this->rosterMember($association, AssociationPosition::Secretary);
        $treasurer = $this->rosterMember($association, AssociationPosition::Treasurer);
        OfficerTerm::creating(function (OfficerTerm $term) use ($treasurer): void {
            if ($term->membership_id === $treasurer) {
                $this->assertDatabaseCount('association_position_audits', 1);
                throw ValidationException::withMessages(['position' => 'The second position could not be assigned.']);
            }
        });

        $this->actingAs($this->admin)->patchJson(route('admin.associations.officers.swap', $association), [
            'roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association),
            'first_membership_id' => $secretary, 'second_membership_id' => $treasurer,
        ])->assertUnprocessable()->assertJsonValidationErrors('position');

        $this->assertPosition($secretary, AssociationPosition::Secretary);
        $this->assertPosition($treasurer, AssociationPosition::Treasurer);
        self::assertSame(2, OfficerTerm::query()->where('association_id', $association->id)->count());
        $this->assertCurrentTerm($secretary, AssociationPosition::Secretary, '2026-11-27');
        $this->assertCurrentTerm($treasurer, AssociationPosition::Treasurer, '2026-11-27');
        $this->assertDatabaseCount('association_position_audits', 0);
        Log::shouldNotHaveReceived('info');
    }

    public function test_replacement_rejects_a_foreign_inactive_or_existing_holder(): void
    {
        $association = $this->existingAssociation(1);
        $other = $this->existingAssociation(2);
        $president = $this->rosterMember($association, AssociationPosition::President);
        $foreign = $this->rosterMember($other);
        $inactive = $this->rosterMember($association);
        DB::table('memberships')->where('id', $inactive)->update(['ended_on' => self::TODAY]);
        $route = route('admin.associations.president.update', $association);

        $this->actingAs($this->admin)->patchJson($route, ['roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association), 'membership_id' => $foreign])
            ->assertNotFound()->assertJsonPath('message', 'Select an active member of this association.');
        $this->patchJson($route, ['roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association), 'membership_id' => $inactive])->assertUnprocessable()
            ->assertJsonValidationErrors(['membership_id' => 'Select an active member of this association.']);
        $this->patchJson($route, ['roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association), 'membership_id' => $president])->assertUnprocessable()
            ->assertJsonValidationErrors(['membership_id' => 'This member already holds the selected position.']);
        $this->assertPosition($president, AssociationPosition::President);
        $this->assertDatabaseCount('association_position_audits', 0);
    }

    public function test_only_administrators_can_replace_or_swap_officers(): void
    {
        $association = $this->existingAssociation(1);
        $president = $this->rosterMember($association, AssociationPosition::President);
        $member = User::factory()->create();
        $incoming = $this->rosterMember($association, user: $member);

        foreach ([$this->officer, $member] as $actor) {
            $this->actingAs($actor)->patchJson(route('admin.associations.president.update', $association), [
                'roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association),
                'membership_id' => $incoming,
            ])->assertForbidden();
            $this->patchJson(route('admin.associations.officers.swap', $association), [
                'roster_revision' => app(AssociationOfficerService::class)->rosterRevision($association),
                'first_membership_id' => $president, 'second_membership_id' => $incoming,
            ])->assertForbidden();
        }

        $this->assertPosition($president, AssociationPosition::President);
        $this->assertPosition($incoming, AssociationPosition::Member);
        $this->assertDatabaseCount('association_position_audits', 0);
    }

    private function rosterMember(Association $association, AssociationPosition $position = AssociationPosition::Member, ?User $user = null): string
    {
        $member = new Membership;
        $member->forceFill([
            'association_id' => $association->id, 'user_id' => $user?->id,
            'first_name' => 'Roster '.Str::ulid(), 'last_name' => 'Member',
            'birth_date' => '1985-02-03', 'joined_on' => '2026-11-27',
            'association_role_id' => $position->id(), 'association_role_set' => true,
        ])->save();
        $id = $member->id;
        if ($position !== AssociationPosition::Member) {
            UuidRecord::insert(DB::table('officer_terms'), [
                'association_id' => $association->id, 'membership_id' => $id, 'position' => $position->value,
                'starts_on' => '2026-11-27', 'appointed_by' => $this->admin->id,
            ]);
        }

        return $id;
    }

    private function assertPosition(string $membershipId, AssociationPosition $position): void
    {
        $this->assertDatabaseHas('memberships', ['id' => $membershipId, 'association_role_id' => $position->id()]);
    }

    private function assertCurrentTerm(string $membershipId, AssociationPosition $position, string $startedOn = self::TODAY): void
    {
        $this->assertDatabaseHas('officer_terms', [
            'membership_id' => $membershipId, 'position' => $position->value, 'starts_on' => $startedOn, 'ends_on' => null,
        ]);
    }

    private function assertAudit(Association $association, string $membershipId, AssociationPosition $previous, AssociationPosition $position): void
    {
        $this->assertDatabaseHas('association_position_audits', [
            'association_id' => $association->id, 'membership_id' => $membershipId, 'actor_id' => $this->admin->id,
            'previous_position' => $previous->value, 'position' => $position->value,
        ]);
    }
}
