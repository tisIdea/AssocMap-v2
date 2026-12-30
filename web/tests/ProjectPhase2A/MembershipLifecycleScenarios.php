<?php

namespace Tests\ProjectPhase2A;

use App\Models\AccountStatus;
use App\Models\AssociationPosition;
use App\Models\FinanceVerificationStatus;
use App\Models\Membership;
use App\Models\User;
use App\Services\AssociationMeetings;
use App\Services\AssociationOfficerService;
use App\Services\MembershipClaims;
use App\Services\MembershipLifecycle;
use App\Services\ProductionCycleSummary;
use App\Services\Project\Finances;
use App\Services\SystemUserAccess;
use App\Support\UuidRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

trait MembershipLifecycleScenarios
{
    private function lifecyclePresident(string $position = 'president'): User
    {
        $actor = User::factory()->create();
        $this->assignOfficer($this->association, $actor, $this->yesterday, position: $position);

        return $actor;
    }

    private function lifecycleUrl(Membership $member): string
    {
        return route('member.associations.roster.lifecycle', [$this->association, $member]);
    }

    public function test_lifecycle_archival_and_restoration_rotate_access_and_keep_periods(): void
    {
        Mail::fake();
        $president = $this->lifecyclePresident();
        $formerAccount = User::factory()->create();
        $member = $this->membershipRecord($this->association, ['user_id' => $formerAccount->id, 'joined_on' => $this->yesterday]);
        $positions = app(AssociationOfficerService::class);
        $positions->changePosition($this->admin, $this->association, $member->id, AssociationPosition::Treasurer, app(AssociationOfficerService::class)->rosterRevision($this->association));
        $login = ['email' => $formerAccount->email, 'password' => 'password'];
        $this->post('/login', $login)->assertRedirect('/association');
        $archiveUrl = route('member.associations.roster', ['association' => $this->association, 'status' => 'archived']);
        $this->get(route('member.associations.roster', $this->association))->assertOk()->assertDontSee('Confirm archive')->assertDontSee($archiveUrl);
        $this->get($archiveUrl)->assertForbidden();
        $this->patchJson($this->lifecycleUrl($member), ['action' => 'archive', 'reason' => 'Synthetic'])->assertForbidden();

        $service = app(MembershipLifecycle::class);
        $service->change($president, $this->association->id, $member->id, false, 'Synthetic archival');
        $this->get('/association')->assertForbidden();
        $this->assertGuest();
        $this->postJson('/login', $login)->assertUnprocessable();
        $archived = $formerAccount->fresh();
        self::assertTrue($archived->membershipAccessIsRevoked());
        self::assertNotSame($formerAccount->remember_token, $archived->remember_token);
        self::assertSame($this->today, $member->refresh()->ended_on->toDateString());
        self::assertSame($this->today, $member->officerTerms()->sole()->ends_on->toDateString());
        self::assertSame('member', $member->position);
        $this->travel(3)->days();
        $this->actingAs($president)->get(route('member.associations.roster', $this->association))->assertOk()->assertSee($archiveUrl);
        $this->get($archiveUrl)->assertOk()->assertSee($this->lifecycleUrl($member))
            ->assertSee('>Inactive</span>', false)->assertDontSee('1985-01-01')
            ->assertSee('Restore member '.$member->full_name)->assertSee('Previously active accounts regain access automatically.');
        $this->patch($this->lifecycleUrl($member), ['action' => 'restore'])->assertSessionHas('status');
        $this->get($archiveUrl)->assertOk()->assertDontSee($this->lifecycleUrl($member));
        $this->get(route('member.associations.roster', ['association' => $this->association, 'q' => $member->first_name]))
            ->assertOk()->assertSee($member->full_name)->assertSee('>Active</span>', false)->assertDontSee('>Inactive</span>', false);
        auth('web')->logout();
        $restored = $member->restoredMembership()->sole();
        self::assertNotSame($member->id, $restored->id);
        self::assertSame($this->today, $member->refresh()->ended_on->toDateString());
        self::assertSame(now('Asia/Manila')->toDateString(), $restored->joined_on->toDateString());
        self::assertSame('member', $restored->position);
        self::assertFalse($restored->officerTerms()->exists());
        self::assertSame($formerAccount->id, $restored->user_id);
        self::assertFalse($formerAccount->refresh()->membershipAccessIsRevoked());
        self::assertNotSame($archived->access_version, $formerAccount->access_version);
        $this->post('/login', $login)->assertRedirect('/association');
        $this->get('/association')->assertOk();
        self::assertSame(2, DB::table('membership_lifecycle_events')->where('membership_id', $member->id)->count());
    }

    public function test_lifecycle_same_day_archival_preserves_constraints_and_rejects_stale_or_foreign_requests(): void
    {
        $president = $this->lifecyclePresident();
        $other = $this->membershipOtherAssociation();
        $outsider = $this->membershipRecord($other);
        $member = $this->membershipRecord($this->association);
        $presidentRow = $this->association->memberships()->where('user_id', $president->id)->sole();
        $payload = ['action' => 'archive', 'reason' => 'Synthetic yes'];
        $this->patchJson($this->lifecycleUrl($member), $payload)->assertUnauthorized();
        $this->actingAs($this->admin)->patchJson($this->lifecycleUrl($member), $payload)->assertForbidden();
        $this->actingAs($president)->patchJson($this->lifecycleUrl($presidentRow), $payload)->assertJsonValidationErrors('membership');
        $this->patchJson($this->lifecycleUrl($outsider), $payload)->assertNotFound();
        $this->patchJson($this->lifecycleUrl($member), ['reason' => '   '] + $payload)->assertJsonValidationErrors('reason');
        $this->get(route('member.associations.roster', $this->association))->assertOk()->assertSee('Confirm archive');
        $this->patch($this->lifecycleUrl($member), $payload)->assertSessionHas('status');
        self::assertSame($this->today, $member->refresh()->archived_on->toDateString());
        self::assertSame($this->future(), $member->ended_on->toDateString());
        self::assertFalse(Membership::whereKey($member->id)->currentOn($this->today)->exists());
        $this->patchJson($this->lifecycleUrl($member), $payload)->assertJsonValidationErrors('membership');
        $this->patchJson($this->lifecycleUrl($member), ['action' => 'restore'])->assertJsonValidationErrors('membership');
        $archiveUrl = route('member.associations.roster', ['association' => $this->association, 'status' => 'archived']);
        $this->get($archiveUrl)->assertOk()->assertSee('Available '.$this->future().' (Manila)')->assertDontSee('Restore member');
        $this->travel(1)->day();
        $this->get($archiveUrl)->assertOk()->assertSee('Restore member')->assertSee('value="restore"', false);
        $this->patch($this->lifecycleUrl($member), ['action' => 'restore'])->assertSessionHas('status');
        $this->patchJson($this->lifecycleUrl($member), ['action' => 'restore'])->assertJsonValidationErrors('membership');
        self::assertSame(2, DB::table('membership_lifecycle_events')->where('membership_id', $member->id)->count());
    }

    public function test_lifecycle_restoration_preserves_admin_suspension_pending_activation_and_conflicts(): void
    {
        Mail::fake();
        $president = $this->lifecyclePresident();
        $user = User::factory()->create();
        app(SystemUserAccess::class)->change($this->admin, $user->id, 'deactivate', 'Synthetic restriction', $user->access_version);
        $suspended = $this->membershipRecord($this->association, ['user_id' => $user->id, 'joined_on' => $this->yesterday]);
        $pending = $this->membershipRecord($this->association, ['joined_on' => $this->yesterday]);
        $unlinked = $this->membershipRecord($this->association, ['joined_on' => $this->yesterday]);
        app(MembershipClaims::class)->requestManualActivation($this->activationFixture($pending, 'manual', 'lifecycle@example.test'), false);
        $pending->refresh();
        $service = app(MembershipLifecycle::class);
        foreach ([$suspended, $pending, $unlinked] as $target) {
            $service->change($president, $this->association->id, $target->id, false, 'Synthetic transition');
            $service->change($president, $this->association->id, $target->id, true, null);
        }
        self::assertSame(AccountStatus::Suspended, $user->fresh()->status);
        self::assertSame($this->admin->id, $user->fresh()->admin_suspended_by);
        self::assertSame(AccountStatus::Invited, $pending->user->status);
        $this->assertDatabaseHas('membership_activations', [
            'membership_id' => $pending->restoredMembership()->sole()->id, 'user_id' => $pending->user_id, 'pending_approval' => true,
        ]);
        app(MembershipClaims::class)->reviewActivation($this->admin, $pending->restoredMembership()->sole()->id, approve: true);
        self::assertSame(AccountStatus::Active, $pending->user->fresh()->status);
        self::assertNull($unlinked->restoredMembership()->sole()->user_id);

        $conflict = $this->membershipRecord($this->association, ['joined_on' => $this->yesterday]);
        $service->change($president, $this->association->id, $conflict->id, false, 'Synthetic conflict');
        $this->membershipRecord($this->membershipOtherAssociation(), $conflict->only(['first_name', 'last_name', 'birth_date']));
        $this->actingAs($president)->patchJson($this->lifecycleUrl($conflict), ['action' => 'restore'])->assertJsonValidationErrors('membership');
        self::assertFalse($conflict->restoredMembership()->exists());
    }

    public function test_lifecycle_assigned_field_officer_can_replace_and_stale_or_expired_actors_lose_authority(): void
    {
        $former = $this->lifecyclePresident();
        $oldPresident = $this->association->memberships()->where('user_id', $former->id)->sole();
        $successor = User::factory()->create();
        $incoming = $this->membershipRecord($this->association, ['user_id' => $successor->id]);
        $service = app(AssociationOfficerService::class);
        $revision = $service->rosterRevision($this->association);
        $route = route('field-officer.associations.officers.update', $this->association);
        $payload = ['membership_id' => $incoming->id, 'position' => 'president', 'roster_revision' => $revision];
        $this->actingAs($this->formerFo)->patchJson($route, $payload)->assertForbidden();
        $this->actingAs($this->fo)->get(route('field-officer.associations.officers.appoint', $this->association))->assertOk()->assertSee($revision);
        $this->patch($route, $payload)->assertSessionHas('status');
        $this->patchJson($route, $payload)->assertJsonValidationErrors('position');
        $this->actingAs($former)->patchJson($this->lifecycleUrl($incoming), ['action' => 'archive', 'reason' => 'Stale'])->assertForbidden();
        $this->actingAs($successor)->patch($this->lifecycleUrl($oldPresident), ['action' => 'archive', 'reason' => 'Former President'])->assertSessionHas('status');

        $incoming->officerTerms()->update(['ends_on' => $this->today]);
        $this->patchJson($this->lifecycleUrl($oldPresident), ['action' => 'restore'])->assertForbidden();
    }

    public function test_lifecycle_vacancy_cover_preserves_finance_review_and_expires_at_replacement(): void
    {
        $president = $this->lifecyclePresident();
        $vice = $this->lifecyclePresident('vice_president');
        [$project, , $treasurer, $harvest] = $this->financeHarvest();
        $member = $this->association->memberships()->where('user_id', $treasurer->id)->sole();
        app(MembershipLifecycle::class)->change($president, $this->association->id, $member->id, false, 'Synthetic vacancy');
        $finance = app(Finances::class);
        self::assertTrue($president->can('recordFinance', $project));
        self::assertTrue(app(ProductionCycleSummary::class)->workspace($vice, $project)['canReadHarvest']);
        $this->denies(fn () => $finance->sale($vice, $project, $harvest, $this->today, 2, 10), 'substitution reason');
        $sale = $finance->sale($vice, $project, $harvest, $this->today, 2, 10, reason: 'Treasurer vacancy');
        self::assertSame($vice->id, $sale->recorded_by);
        self::assertSame(AssociationPosition::Treasurer, $sale->covered_role);
        self::assertSame('Treasurer vacancy', $sale->fallback_reason);
        self::assertSame(FinanceVerificationStatus::PendingVerification, $sale->status);
        $this->denies(fn () => $finance->review($president, $project, $sale, true));
        $successor = User::factory()->create();
        $incoming = $this->membershipRecord($this->association, ['user_id' => $successor->id]);
        app(AssociationOfficerService::class)->replace($this->fo, $this->association, AssociationPosition::Treasurer, $incoming->id, app(AssociationOfficerService::class)->rosterRevision($this->association));
        $this->denies(fn () => $finance->sale($vice, $project, $harvest, $this->today, 2, 10, reason: 'Stale vacancy'));
        self::assertTrue($successor->can('recordFinance', $project));
        self::assertSame($vice->id, $sale->fresh()->recorded_by);
        $finance->review($this->fo, $project, $sale, true);
        self::assertSame(FinanceVerificationStatus::Verified, $sale->fresh()->status);
    }

    public function test_lifecycle_secretary_cover_records_reason_and_preserves_unfinished_meeting_for_successor(): void
    {
        $president = $this->lifecyclePresident();
        $vice = $this->lifecyclePresident('vice_president');
        $secretary = $this->association->memberships()->where('user_id', $this->secretary->id)->sole();
        app(MembershipLifecycle::class)->change($president, $this->association->id, $secretary->id, false, 'Synthetic vacancy');
        $meeting = $this->membershipMeeting([], 1);
        $params = [$this->association, $meeting];
        $applicant = UuidRecord::insert(DB::table('membership_applications'), [
            'association_id' => $this->association->id, 'first_name' => 'Synthetic', 'last_name' => 'Applicant',
            'birth_date' => '1985-01-01', 'contact_email' => 'meeting-cover@example.test',
            'consented_at' => AssociationMeetings::databaseInstant(now()->subDays(2)),
        ]);
        $this->actingAs($vice)->get(route('member.meetings', ['association' => $this->association, 'meeting' => $meeting]))
            ->assertOk()->assertSee('Acting Secretary reason');
        $this->putJson(route('member.meetings.attendance', $params), $this->meetingSnapshot($meeting))->assertJsonValidationErrors('substitution_reason');
        $attendance = ['application_ids' => [$applicant]];
        $this->putJson(route('member.meetings.attendance', $params), $this->meetingSnapshot($meeting) + $attendance + ['substitution_reason' => 'Covering vacant office'])->assertNoContent();
        $successor = User::factory()->create();
        $incoming = $this->membershipRecord($this->association, ['user_id' => $successor->id]);
        app(AssociationOfficerService::class)->replace($this->fo, $this->association, AssociationPosition::Secretary, $incoming->id, app(AssociationOfficerService::class)->rosterRevision($this->association));
        $this->patchJson(route('member.meetings.decide', $params), $this->meetingSnapshot($meeting) + ['status' => 'finalized'])->assertForbidden();
        $this->actingAs($successor)->putJson(route('member.meetings.attendance', $params), $this->meetingSnapshot($meeting) + $attendance)->assertNoContent();
        $this->assertDatabaseHas('meeting_attendance', [
            'meeting_id' => $meeting, 'application_id' => $applicant, 'recorded_by' => $vice->id,
            'substitution_reason' => 'Covering vacant office',
        ]);
        $this->patchJson(route('member.meetings.decide', $params), $this->meetingSnapshot($meeting) + ['status' => 'finalized'])->assertNoContent();
        $this->assertDatabaseHas('association_meetings', ['id' => $meeting, 'finalized_by' => $successor->id, 'decided_by' => $successor->id]);
    }

    public function test_lifecycle_rollback_restores_roster_and_active_access(): void
    {
        $president = $this->lifecyclePresident();
        $target = $this->membershipRecord($this->association, ['joined_on' => $this->yesterday, 'user_id' => User::factory()->create()->id]);
        DB::beginTransaction();
        try {
            app(MembershipLifecycle::class)->change($president, $this->association->id, $target->id, false, 'Synthetic rollback');
            self::assertTrue($target->user->membershipAccessIsRevoked());
            $this->assertDatabaseHas('membership_lifecycle_events', ['membership_id' => $target->id, 'action' => 'archive']);
        } finally {
            DB::rollBack();
        }
        self::assertNull($target->refresh()->ended_on);
        self::assertFalse($target->user->membershipAccessIsRevoked());
        $this->assertDatabaseMissing('membership_lifecycle_events', ['membership_id' => $target->id]);
    }
}
