<?php

namespace Tests\ProjectPhase2A;

use App\Models\Membership;
use App\Models\User;
use App\Services\AssociationAccountAccess;
use App\Services\MembershipApplications;
use App\Services\MembershipClaims;
use App\Support\RosterIdentity;
use App\Support\UuidRecord;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait AdminMembershipScenarios
{
    public function test_application_directory_and_association_actions_follow_the_viewer_role(): void
    {
        $id = $this->lifecycleApplicant();
        $directory = route('field-officer.workspace.member-applications');
        $details = route('membership-applications.review', $id);
        $this->actingAs($this->fo)->get(route('field-officer.associations.show', $this->association))
            ->assertOk()->assertSee('Review membership applications')->assertDontSee('Attendance corrections')
            ->assertDontSee(route('field-officer.corrections', $this->association));
        $this->get($directory.'?q=Returning&status=submitted')->assertOk()
            ->assertSee('Clear filters')->assertSee('Test Returning')->assertSee('Review and verify')->assertSee($details);
        $this->get($directory.'?status=approved')->assertOk()
            ->assertSee('No applications match')->assertDontSee('Test Returning');
        $this->get($details)->assertOk()->assertSee('Application progress')
            ->assertSee('Back to applications')->assertSee('Verify application')->assertSee('Return for correction')
            ->assertDontSee('Residence: Not available,')->assertDontSee('href="tel:"', false);

        $this->actingAs($this->secretary)->get(route('membership-applications.attendance', $this->association))
            ->assertOk()->assertSee('Test Returning')->assertSee('Manage meeting attendance')
            ->assertDontSee('Application reference')->assertDontSee('Review and verify')->assertDontSee($details);
    }

    public function test_staff_roster_preview_and_full_list_show_age_only_with_current_access(): void
    {
        $birthDate = today('Asia/Manila')->subYears(32)->toDateString();
        $this->membershipRecord($this->association, ['first_name' => 'Rosario', 'birth_date' => $birthDate]);

        foreach (['admin' => $this->admin, 'field-officer' => $this->fo] as $workspace => $actor) {
            $this->actingAs($actor);
            foreach (['show' => 'member_search', 'members.index' => 'q'] as $page => $filter) {
                $url = route($workspace.'.associations.'.$page, [$this->association, $filter => 'Rosario']);
                $this->get($url)->assertOk()->assertSee('Rosario')->assertSee('<th scope="col">Age</th>', false)
                    ->assertSee('Age </span>32</td>', false)->assertDontSee($birthDate);
            }
        }

        $this->actingAs($this->formerFo)->get(route('field-officer.associations.show', $this->association))->assertForbidden();
        $this->get(route('field-officer.associations.members.index', $this->association))->assertNotFound();
    }

    private function formerMember(bool $suspended = false): array
    {
        $owner = User::factory()->create(['membership_access_revoked_at' => now(), 'status' => $suspended ? 'suspended' : 'active',
            'admin_suspended_by' => $suspended ? $this->admin->id : null]);
        $prior = $this->membershipRecord($this->membershipOtherAssociation(), [
            'user_id' => $owner->id, 'first_name' => 'Test', 'last_name' => 'Returning', 'joined_on' => $this->yesterday,
            'archived_on' => $this->today, 'ended_on' => $this->today, 'association_role_set' => true,
        ]);
        UuidRecord::insert(DB::table('officer_terms'), ['membership_id' => $prior->id, 'association_id' => $prior->association_id,
            'position' => 'treasurer', 'starts_on' => $this->yesterday, 'ends_on' => $this->today, 'appointed_by' => $this->admin->id]);

        return [$owner->refresh(), $prior->refresh()];
    }

    private function importedReturn(): array
    {
        [$owner, $prior] = $this->formerMember();
        $member = $this->membershipRecord($this->association, ['first_name' => 'Test', 'last_name' => 'Returning', 'association_role_set' => true]);
        $data = ['email' => $owner->email, 'birth_date' => '1985-01-01', 'source' => 'imported',
            'association_id' => $this->association->id, 'membership_id' => $member->id];

        return [$owner, $prior, $member, $data];
    }

    private function reviewLink(array $data): array
    {
        $this->actingAs($this->admin)->post(route('admin.claims.preview'), $data)->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.claims.confirm'));
        $page = $this->get(route('admin.claims.confirm'))->assertOk()->assertSee('Link Membership')
            ->assertSee($data['email'])->assertSee('Archived')->assertSee('Test Returning')->assertSee('Member')
            ->assertDontSee('1985-01-01')->assertDontSee('AM-TR-');

        return ['token' => $page->viewData('token'), 'identity_checked' => '1', 'ownership_checked' => '1', 'reason' => 'Verified in person'];
    }

    private function acceptedReturn(): string
    {
        $id = $this->lifecycleApplicant();
        foreach ([3, 2, 1] as $day) {
            $this->membershipMeeting([$id], $day, true);
        }
        self::assertSame('approved', app(MembershipApplications::class)->verify($this->fo, $id, [])['status']);

        return $id;
    }

    public function test_admin_membership_imported_return_preserves_account_history_and_member_only_access(): void
    {
        [$owner, $prior, $member, $data] = $this->importedReturn();
        $counts = [User::count(), Membership::count(), DB::table('membership_applications')->count()];
        $this->actingAs($this->admin)->get(route('admin.claims.index'))->assertOk()->assertSee('Link an Existing Account');
        $this->postJson(route('admin.claims.roster'), $data + ['search' => 'Returning'])
            ->assertExactJson([['id' => $member->id, 'name' => 'Test Returning']]);
        $confirm = $this->reviewLink($data);
        $this->post(route('admin.claims.return'), $confirm)->assertSessionHasNoErrors()->assertRedirect(route('admin.claims.index'));
        self::assertSame($counts, [User::count(), Membership::count(), DB::table('membership_applications')->count()]);
        self::assertSame($owner->id, $member->refresh()->user_id);
        self::assertSame($prior->getAttributes(), $prior->fresh()->getAttributes());
        self::assertSame($this->today, $prior->officerTerms()->sole()->ends_on->toDateString());
        self::assertNotSame($owner->access_version, $owner->fresh()->access_version);
        $access = app(AssociationAccountAccess::class);
        self::assertSame([$member->id], $access->memberships($owner->refresh())->pluck('id')->all());
        self::assertSame([], $access->positions($member));
        self::assertFalse($access->canActAs($owner, $prior->association_id, 'treasurer'));
        $event = DB::table('account_lifecycle_events')->where('membership_id', $member->id)->sole();
        self::assertSame(['returning_member_linked', $this->admin->id, $owner->id, null, 'Verified in person'],
            [$event->action, $event->actor_id, $event->user_id, $event->application_id, $event->reason]);
        self::assertSame($prior->id, json_decode($event->changes)->previous_membership_id);
        $this->postJson(route('admin.claims.return'), $confirm)->assertUnprocessable();
        $this->postJson(route('admin.claims.preview'), $data)->assertUnprocessable();
        $this->actingAs($owner)->get(route('member.associations.roster', $member->association_id))->assertForbidden();
        $this->post('/login', ['email' => $owner->email, 'password' => 'password'])->assertRedirect('/association');
        $this->get(route('member.associations.roster', $prior->association_id))->assertNotFound();
        $this->get(route('member.associations.roster', $member->association_id))->assertOk();
    }

    public function test_admin_membership_new_online_approval_needs_receipt_and_preserves_suspension(): void
    {
        [$owner] = $this->formerMember(true);
        $id = $this->acceptedReturn();
        $member = Membership::findOrFail(DB::table('membership_applications')->where('id', $id)->value('membership_id'));
        $data = ['source' => 'online', 'email' => $owner->email, 'birth_date' => '1985-01-01',
            'tracking_number' => 'AM-TR-20261226-000001-'.str_repeat('A', 32)];
        $this->actingAs($this->admin)->postJson(route('admin.claims.preview'), ['tracking_number' => str_replace('AAAA', 'BBBB', $data['tracking_number'])] + $data)->assertUnprocessable();
        $this->postJson(route('admin.claims.preview'), ['source' => 'imported', 'membership_id' => $member->id,
            'association_id' => $this->association->id, 'tracking_number' => null] + $data)->assertUnprocessable();
        $confirm = $this->reviewLink($data);
        $this->get(route('admin.claims.confirm'))->assertSee('Suspended');
        $this->post(route('admin.claims.return'), $confirm)->assertSessionHasNoErrors()->assertRedirect();
        self::assertSame($owner->id, $member->fresh()->user_id);
        self::assertSame($this->admin->id, $owner->refresh()->admin_suspended_by);
        self::assertFalse($owner->is_active);
        self::assertNull($owner->membership_access_revoked_at);
        self::assertFalse(app(AssociationAccountAccess::class)->memberships($owner)->exists());
        $this->assertDatabaseHas('account_lifecycle_events', ['action' => 'returning_member_linked', 'actor_id' => $this->admin->id,
            'user_id' => $owner->id, 'application_id' => $id, 'membership_id' => $member->id]);
    }

    public function test_admin_membership_refuses_wrong_roles_conflicts_unverified_and_stale_links(): void
    {
        [$owner, $prior, $member, $data] = $this->importedReturn();
        $preview = route('admin.claims.preview');
        foreach ([$this->fo, $this->secretary] as $actor) {
            $this->actingAs($actor)->postJson($preview, $data)->assertForbidden();
            $this->postJson(route('admin.claims.roster'), $data)->assertForbidden();
            $this->postJson(route('admin.claims.return'), $data)->assertForbidden();
        }
        $this->actingAs($this->admin)->postJson($preview, ['birth_date' => '1990-01-01'] + $data)->assertUnprocessable();
        $this->postJson($preview, ['association_id' => $prior->association_id] + $data)->assertUnprocessable();
        $this->postJson($preview, ['email' => $this->secretary->email] + $data)->assertUnprocessable();
        $confirm = $this->reviewLink($data);
        $save = route('admin.claims.return');
        foreach (['identity_checked', 'ownership_checked', 'reason'] as $field) {
            $this->postJson($save, [$field => ' '] + $confirm)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->postJson($save, ['token' => (string) Str::uuid()] + $confirm)->assertUnprocessable();
        $member->increment('activation_revision');
        $this->postJson($save, $confirm)->assertUnprocessable();
        $prior->forceFill(['fishr_number' => 'old-registry'])->save();
        $member->forceFill(['fishr_number' => 'new-registry'])->save();
        $this->postJson($preview, $data)->assertUnprocessable();
        $member->forceFill(['fishr_number' => null])->save();
        $this->membershipRecord($this->membershipOtherAssociation(), ['user_id' => $owner->id]);
        $this->postJson($preview, $data)->assertUnprocessable();
        self::assertNull($member->fresh()->user_id);
        $this->assertDatabaseMissing('account_lifecycle_events', ['membership_id' => $member->id]);
    }

    public function test_admin_membership_competing_reviews_serialize_and_recheck_the_winner(): void
    {
        // Direct fixture inserts leave the transaction advisory lock free until the first actual review.
        $owner = User::factory()->create(['membership_access_revoked_at' => now()]);
        $person = ['first_name' => 'Returning', 'last_name' => 'Competitor', 'birth_date' => '1985-01-01'];
        $fields = $person + RosterIdentity::columns($person) + ['association_role_set' => true];
        UuidRecord::insert(DB::table('memberships'), $fields + ['association_id' => $this->membershipOtherAssociation()->id,
            'user_id' => $owner->id, 'joined_on' => $this->yesterday, 'ended_on' => $this->today]);
        $member = Membership::findOrFail(UuidRecord::insert(DB::table('memberships'), $fields + [
            'association_id' => $this->association->id, 'joined_on' => $this->today]));
        $data = ['source' => 'imported', 'email' => $owner->email, 'birth_date' => $person['birth_date'],
            'association_id' => $this->association->id, 'membership_id' => $member->id];
        $second = User::factory()->create(['role' => 'admin'])->refresh();
        $claims = app(MembershipClaims::class);
        DB::beginTransaction();
        $first = $claims->reviewReturn($this->admin->refresh(), $data);
        $other = $claims->reviewReturn($second, $data);
        DB::rollBack();
        $checks = ['identity_checked' => true, 'ownership_checked' => true, 'reason' => 'Separate identity and account proofs'];
        $connection = app('db.factory')->make(DB::connection()->getConfig(), 'competing-link');
        try {
            $identity = $connection->selectOne('select current_database() as db, host(inet_server_addr()) as host, inet_server_port() as port, current_schema() as schema, pg_backend_pid() as pid');
            self::assertSame(['assocmap_phase1_test', '127.0.0.1', 55433, 'assocmap'], [$identity->db, $identity->host, $identity->port, $identity->schema]);
            self::assertNotSame($identity->pid, DB::scalar('select pg_backend_pid()'));
            $connection->beginTransaction();
            self::assertTrue($connection->scalar('select pg_try_advisory_xact_lock(1095978320, 1)'));
            DB::statement("SET LOCAL lock_timeout = '300ms'");
            try {
                $claims->confirmReturn($this->admin, $first, ['token' => $first['token']] + $checks);
                self::fail('Competing membership writer must block confirmation.');
            } catch (QueryException $error) {
                self::assertSame('55P03', $error->getCode());
            }
            $connection->rollBack();
            self::assertNull($member->fresh()->user_id);
            $claims->confirmReturn($this->admin, $first, ['token' => $first['token']] + $checks);
            self::assertFalse($connection->scalar('select pg_try_advisory_xact_lock(1095978320, 1)'));
        } finally {
            $connection->disconnect();
        }
        $this->membershipValidation(fn () => $claims->confirmReturn($second, $other, ['token' => $other['token']] + $checks), 'returning');
        self::assertSame($owner->id, $member->fresh()->user_id);
        self::assertSame(1, DB::table('account_lifecycle_events')->where('membership_id', $member->id)->count());
    }

    public function test_admin_membership_rechecks_receipt_and_rejects_officers_and_ambiguous_registry_owners(): void
    {
        [$owner] = $this->formerMember();
        $id = $this->acceptedReturn();
        $member = Membership::findOrFail(DB::table('membership_applications')->where('id', $id)->value('membership_id'));
        $data = ['source' => 'online', 'email' => $owner->email, 'birth_date' => '1985-01-01',
            'tracking_number' => 'AM-TR-20261226-000001-'.str_repeat('A', 32)];
        $confirm = $this->reviewLink($data);
        DB::table('membership_applications')->where('id', $id)->update(['tracking_access_hash' => bcrypt(str_repeat('B', 32))]);
        $this->postJson(route('admin.claims.return'), $confirm)->assertUnprocessable();
        $data['tracking_number'] = 'AM-TR-20261226-000001-'.str_repeat('B', 32);
        $term = UuidRecord::insert(DB::table('officer_terms'), ['association_id' => $this->association->id,
            'membership_id' => $member->id, 'position' => 'treasurer', 'appointed_by' => $this->admin->id, 'starts_on' => $this->today]);
        $this->postJson(route('admin.claims.preview'), $data)->assertUnprocessable();
        DB::table('officer_terms')->where('id', $term)->update(['ends_on' => $this->today]);
        $this->membershipRecord($this->membershipOtherAssociation(), [
            'user_id' => User::factory()->create()->id, 'fishr_number' => 'claimed-id',
            'joined_on' => $this->yesterday, 'ended_on' => $this->today,
        ]);
        $member->forceFill(['fishr_number' => 'CLAIMED-ID'])->save();
        $this->postJson(route('admin.claims.preview'), $data)->assertUnprocessable();
        self::assertNull($member->fresh()->user_id);
    }

    public function test_admin_membership_monitor_filters_and_paginates_without_private_fields(): void
    {
        $id = $this->lifecycleApplicant();
        $url = 'admin.workspace.member-applications';
        $this->actingAs($this->admin)->get(route($url))->assertOk()->assertSee('View only')->assertSee('Test Returning')
            ->assertDontSee('returning@example.test')->assertDontSee('AM-TR-')->assertDontSee('1985-01-01');
        foreach (['q' => 'absent-synthetic', 'association' => $this->membershipOtherAssociation()->id, 'status' => 'approved'] as $field => $value) {
            $this->get(route($url, [$field => $value] + ['q' => 'Test Returning']))->assertOk()->assertSee('No applications match your filters.');
        }
        $this->getJson(route($url, ['status' => 'invalid']))->assertUnprocessable();
        for ($i = 0; $i < 26; $i++) {
            UuidRecord::insert(DB::table('membership_applications'), ['association_id' => $this->association->id, 'first_name' => 'Monitor',
                'last_name' => 'Synthetic'.$i, 'birth_date' => '1985-01-01', 'contact_email' => "private-$i@example.test",
                'submitted_at' => now(), 'consented_at' => now()]);
        }
        $filters = ['association' => $this->association->id, 'q' => 'mONitor', 'status' => 'submitted'];
        $this->get(route($url, $filters))->assertViewHas('queue', fn ($queue) => $queue->count() === 25 && $queue->total() === 26)
            ->assertSee('page=2')->assertDontSee('private-')->assertDontSee($id);
        $this->get(route($url, $filters + ['page' => 2]))->assertViewHas('queue', fn ($queue) => $queue->count() === 1);
    }

    public function test_admin_membership_attendance_history_preserves_the_list_page_and_filters(): void
    {
        $id = $this->lifecycleApplicant();
        DB::table('membership_applications')->where('id', $id)->update(['submitted_at' => now()->subDays(14)]);
        foreach (range(1, 11) as $days) {
            $this->membershipMeeting([$id], $days, true);
        }
        $url = route('admin.applications.show', ['application' => $id, 'page' => 2, 'q' => 'Returning']);
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('meetings=2')->assertDontSee('Qualifying meeting 11');
        $this->get($url.'&meetings=2')->assertOk()->assertSee('Qualifying meeting 11')->assertSee('page=2')->assertSee('q=Returning');
    }

    public function test_admin_membership_monitor_shows_attendance_and_history_but_denies_direct_actions(): void
    {
        $id = $this->lifecycleApplicant();
        $meeting = $this->membershipMeeting([$id], 1, true);
        $show = route('admin.applications.show', $id);
        $this->actingAs($this->fo)->get(route('admin.workspace.member-applications'))->assertForbidden();
        $this->get($show)->assertForbidden();
        $this->get(route('membership-applications.review', $id))->assertOk();
        $this->postJson(route('membership-applications.verify', $id), ['verified' => true])->assertOk();
        $this->actingAs($this->secretary)->get($show)->assertForbidden();
        $this->actingAs($this->admin)->getJson($show)->assertOk()->assertSee('View only')->assertSee('1 of 3')->assertSee('Attended')
            ->assertSee('Qualifying meeting')->assertSee('Verified')->assertSee('Submitted')->assertDontSee('AM-TR-')
            ->assertDontSee('1985-01-01')->assertDontSee('returning@example.test')->assertDontSee('tracking_access_hash')
            ->assertDontSee('/documents/')->assertDontSee('Link Membership')->assertDontSee('encrypted_details');
        $this->get(route('membership-applications.document', [$id, 0]))->assertForbidden();
        $this->postJson(route('membership-applications.verify', $id), ['verified' => true])->assertForbidden();
        foreach (['returned', 'declined', 'approved'] as $decision) {
            $this->postJson(route('membership-applications.review-decision', $id), compact('decision'))->assertForbidden();
        }
        $this->postJson(route('membership-applications.decide', $id))->assertForbidden();
        $this->patchJson(route('membership-applications.open', $this->association), ['open' => false])->assertForbidden();
        $this->putJson(route('member.meetings.attendance', [$this->association, $meeting]))->assertForbidden();
        $this->deleteJson($show)->assertStatus(405);
        $this->patchJson($show)->assertStatus(405);
        $this->postJson($show)->assertStatus(405);
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'verified', 'membership_id' => null]);
    }
}
