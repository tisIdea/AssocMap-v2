<?php

namespace Tests\ProjectPhase2A;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\User;
use App\Services\AssociationAccountAccess;
use App\Services\AssociationOfficerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

trait OfficerContinuityScenarios
{
    public function test_officer_continuity_staff_invitation_keeps_the_reserved_role_and_is_single_use(): void
    {
        Mail::fake();
        $this->withoutVite();
        $url = route('admin.invitations.store');
        $invite = ['email' => 'next-admin@example.test', 'role' => 'admin'];
        foreach ([$this->fo, $this->secretary] as $actor) {
            $this->actingAs($actor)->postJson($url, $invite)->assertForbidden();
        }
        $this->actingAs($this->admin)->postJson($url, ['role' => 'association_member'] + $invite)->assertJsonValidationErrors('role');
        $this->post($url, $invite)->assertSessionHas('status');
        $reserved = User::query()->where('email', $invite['email'])->sole();
        self::assertSame(AccountStatus::Invited, $reserved->status);
        $this->postJson($url, ['role' => 'field_officer'] + $invite)->assertJsonValidationErrors('email');
        $this->get(route('admin.invitations.index'))->assertOk()->assertSee('Staff role')->assertSee($invite['email']);
        $link = $this->accountMailLink('AssocMap Administrator invitation');
        $this->post('/logout');
        $this->get($link)->assertOk()->assertSee('Accept System Administrator invitation');
        $data = ['first_name' => 'Synthetic', 'last_name' => 'Administrator', 'role' => 'field_officer'] + $this->replacementPassword();
        $this->post($link, $data)->assertRedirect(route('account.login'));
        $this->post($link, $data)->assertNotFound();
        self::assertSame(AccountRole::Admin, $reserved->fresh()->role);
        self::assertSame(AccountStatus::Active, $reserved->fresh()->status);
        $this->post('/login', ['email' => $invite['email'], 'password' => $data['password']])->assertRedirect('/admin');
    }

    public function test_officer_continuity_suspension_does_not_vacate_a_term_or_prevent_formal_replacement(): void
    {
        $this->withoutVite();
        $treasurer = $this->lifecyclePresident('treasurer');
        $current = $this->officerMembership($this->secretary);
        $access = app(AssociationAccountAccess::class);
        $this->actingAs($this->admin)->patch(route('admin.users.status', $this->secretary), $this->accountStatusPayload())->assertSessionHas('status');
        self::assertFalse($access->coversVacancy($treasurer, $this->association->id, AssociationPosition::Secretary));
        $meeting = $this->membershipMeeting([], 1);
        $save = route('member.meetings.attendance', [$this->association, $meeting]);
        $this->actingAs($treasurer)->putJson($save, $this->meetingSnapshot($meeting) + ['substitution_reason' => 'Not vacant'])->assertForbidden();
        $next = User::factory()->create();
        $incoming = $this->membershipRecord($this->association, ['user_id' => $next->id]);
        $this->actingAs($this->fo)->patch(route('field-officer.associations.officers.update', $this->association),
            $this->currentOfficerRevision() + ['membership_id' => $incoming->id, 'position' => 'secretary'])->assertSessionHas('status');
        $this->actingAs($next)->putJson($save, $this->meetingSnapshot($meeting))->assertNoContent();
        self::assertSame(AccountStatus::Suspended, $this->secretary->fresh()->status);
        self::assertSame($this->admin->id, $this->secretary->fresh()->admin_suspended_by);
        self::assertSame($this->secretary->id, $current->fresh()->user_id);
        self::assertNull($current->fresh()->ended_on);
    }

    public function test_officer_continuity_term_end_is_scoped_reasoned_and_protects_succession(): void
    {
        $this->withoutVite();
        $president = $this->lifecyclePresident();
        $treasurer = $this->lifecyclePresident('treasurer');
        $member = $this->officerMembership($this->secretary);
        $url = route('field-officer.associations.officers.update', $this->association);
        $data = $this->currentOfficerRevision() + ['position' => 'member', 'membership_id' => $member->id, 'reason' => 'Officer resigned'];
        foreach ([$this->formerFo, $president] as $actor) {
            $this->actingAs($actor)->patchJson($url, $data)->assertForbidden();
        }
        $this->actingAs($this->fo)->patchJson($url, ['reason' => ' '] + $data)->assertJsonValidationErrors('reason');
        $this->patchJson($url, ['membership_id' => $this->officerMembership($this->otherSecretary)->id] + $data)->assertNotFound();
        $this->patchJson($url, ['membership_id' => $this->officerMembership($president)->id] + $data)->assertJsonValidationErrors('position');
        $this->patch($url, $data)->assertSessionHas('status');
        $this->patchJson($url, $data)->assertJsonValidationErrors('position');
        $this->patchJson($url, $this->currentOfficerRevision() + $data)->assertJsonValidationErrors('membership_id');
        self::assertNull($member->fresh()->ended_on);
        self::assertSame($member->user_id, $member->fresh()->user_id);
        $this->assertDatabaseHas('officer_terms', ['membership_id' => $member->id, 'position' => 'secretary', 'ends_on' => $this->today]);
        $this->assertDatabaseHas('association_position_audits', ['membership_id' => $member->id, 'actor_id' => $this->fo->id,
            'previous_position' => 'secretary', 'position' => 'member', 'reason' => $data['reason']]);
        $meeting = $this->membershipMeeting([], 1);
        $save = route('member.meetings.attendance', [$this->association, $meeting]);
        $payload = $this->meetingSnapshot($meeting) + ['substitution_reason' => 'Vacant Secretary'];
        $this->putJson($save, $payload)->assertForbidden();
        $this->patchJson(route('member.meetings.decide', [$this->association, $meeting]), $payload + ['status' => 'cancelled'])->assertForbidden();
        $this->actingAs($treasurer)->putJson($save, $payload)->assertNoContent();
        $this->patchJson(route('member.meetings.decide', [$this->association, $meeting]), $payload + ['status' => 'finalized'])->assertNoContent();
        $this->assertDatabaseHas('association_meetings', ['id' => $meeting, 'decided_by' => $treasurer->id, 'substitution_reason' => 'Vacant Secretary']);
    }

    public function test_officer_continuity_swap_and_appointment_reject_outdated_rosters_and_roll_back(): void
    {
        $this->withoutVite();
        $treasurer = $this->lifecyclePresident('treasurer');
        $secretary = $this->officerMembership($this->secretary);
        $secretary->forceFill(['first_name' => 'First', 'birth_date' => '1981-01-01'])->save();
        $this->officerMembership($treasurer)->forceFill(['first_name' => 'Second', 'birth_date' => '1982-01-01'])->save();
        $swap = route('admin.associations.officers.swap', $this->association);
        $appoint = route('admin.associations.president.update', $this->association);
        $pair = ['first_membership_id' => $secretary->id, 'second_membership_id' => $this->officerMembership($treasurer)->id];
        $appointment = ['membership_id' => $secretary->id, 'position' => 'vice_president'];
        $revision = $this->currentOfficerRevision();
        $this->actingAs($this->admin)->get(route('admin.associations.president.edit', $this->association))->assertOk()
            ->assertSee('End officer term')->assertSee('Swap positions')->assertSee($revision['roster_revision']);
        $this->patchJson($swap, $pair)->assertJsonValidationErrors('roster_revision');
        $this->patchJson($appoint, $appointment)->assertJsonValidationErrors('roster_revision');
        DB::beginTransaction();
        try {
            $this->patch($swap, $pair + $revision)->assertSessionHas('status');
            $this->patchJson($swap, $pair + $revision)->assertJsonValidationErrors('position');
            $this->patchJson($appoint, $appointment + $revision)->assertJsonValidationErrors('position');
            $this->patch($swap, $pair + $this->currentOfficerRevision())->assertSessionHas('status');
            $this->patchJson($swap, $pair + $revision)->assertJsonValidationErrors('position');
            self::assertSame(4, DB::table('association_position_audits')->where('association_id', $this->association->id)->count());
        } finally {
            DB::rollBack();
        }
        self::assertSame($revision, $this->currentOfficerRevision());
        $this->assertDatabaseMissing('association_position_audits', ['association_id' => $this->association->id]);
    }

    public function test_officer_continuity_two_vacancies_close_independently(): void
    {
        $cover = $this->lifecyclePresident('vice_president');
        $accounts = app(AssociationAccountAccess::class);
        $service = app(AssociationOfficerService::class);
        $association = $this->association;
        $member = $this->officerMembership($this->secretary);
        $member->forceFill(['first_name' => 'Returning', 'birth_date' => '1984-01-01'])->save();
        self::assertTrue($accounts->coversVacancy($this->secretary, $association->id, AssociationPosition::Treasurer));
        $service->changePosition($this->admin, $association, $member->id, AssociationPosition::Member, $service->rosterRevision($association), reason: 'Term ended');
        foreach ([AssociationPosition::Secretary, AssociationPosition::Treasurer] as $office) {
            self::assertTrue($accounts->coversVacancy($cover, $association->id, $office));
            self::assertFalse($accounts->coversVacancy($this->otherSecretary, $association->id, $office));
        }
        $vacancies = $service->rosterRevision($association);
        $service->replace($this->fo, $association, AssociationPosition::Treasurer, $member->id, $vacancies);
        self::assertTrue($accounts->coversVacancy($cover, $association->id, AssociationPosition::Secretary));
        self::assertFalse($accounts->coversVacancy($cover, $association->id, AssociationPosition::Treasurer));
        $service->changePosition($this->admin, $association, $member->id, AssociationPosition::Member, $service->rosterRevision($association), reason: 'Second vacancy');
        self::assertNotSame($vacancies, $service->rosterRevision($association));
    }

    private function vacateTestOffice(string $office): \Closure
    {
        $term = DB::table('officer_terms')->where('association_id', $this->association->id)
            ->where('position', $office)->whereNull('ends_on')->sole();
        DB::table('officer_terms')->where('id', $term->id)->update(['ends_on' => $this->today]);

        return function () use ($term): void {
            DB::table('officer_terms')->insert([
                'id' => (string) Str::uuid7(), 'association_id' => $term->association_id,
                'membership_id' => $term->membership_id, 'position' => $term->position,
                'starts_on' => $this->today, 'appointed_by' => $this->admin->id,
            ]);
        };
    }

    private function officerMembership(User $user): Membership
    {
        return Membership::query()->where('user_id', $user->id)->currentOn($this->today)->sole();
    }

    private function currentOfficerRevision(): array
    {
        return ['roster_revision' => app(AssociationOfficerService::class)->rosterRevision($this->association)];
    }
}
