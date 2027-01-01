<?php

namespace Tests\Feature;

use App\Mail\AccountMessage;
use App\Models\AccountStatus;
use App\Models\User;
use App\Services\MembershipApplications;
use App\Support\UuidRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\AssociationTestCase;
use Tests\Support\MembershipEmailFixture;
use Tests\Support\UuidFixtures;

class MembershipTrackingTest extends AssociationTestCase
{
    private string $association;

    private string $application;

    private string $number;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $this->association = $this->existingAssociation(1)->id;
        $secret = strtoupper(bin2hex(random_bytes(16)));
        $prefix = 'AM-TA-20261128-000001';
        $this->number = $prefix.'-'.$secret;
        $this->application = UuidRecord::insert(DB::table('membership_applications'), [
            'association_id' => $this->association, 'first_name' => 'Tracking', 'last_name' => 'Applicant',
            'contact_email' => 'private@example.test', 'birth_date' => '1990-04-15',
            'submitted_at' => '2026-11-28T00:20:00+08:00', 'consented_at' => '2026-11-28T00:21:00+08:00',
            'tracking_number' => $prefix, 'tracking_access_hash' => Hash::make($secret),
            'encrypted_details' => 'never-decrypt', 'encrypted_documents' => 'private/path',
        ]);
    }

    private function lookup(): TestResponse
    {
        return $this->postJson('/track-application', ['tracking_number' => $this->number])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee($this->number)->assertDontSee($this->application)->assertDontSee('private@example.test')
            ->assertJsonMissingPath('details')->assertJsonMissingPath('documents')->assertJsonMissingPath('decline_reason')
            ->assertJsonMissingPath('distinct_identity_review')->assertJsonMissingPath('tracking_access_hash');
    }

    private function meeting(int $minute, string $status = 'finalized', bool $present = true, bool $qualifies = true, ?string $association = null): string
    {
        $association ??= $this->association;
        $id = UuidRecord::insert(DB::table('association_meetings'), [
            'association_id' => $association, 'title' => 'Meeting '.$minute, 'location' => 'Hall',
            'starts_at' => sprintf('2026-11-28T00:%02d:00+08:00', $minute),
            'qualifies_for_membership' => $qualifies, 'status' => $status, 'recorded_by' => $this->admin->id,
            'finalized_by' => $status === 'finalized' ? $this->admin->id : null,
            'finalized_at' => $status === 'finalized' ? '2026-11-28T00:30:00+08:00' : null,
        ]);
        if ($present) {
            UuidFixtures::insert(DB::table('meeting_attendance'), [
                'association_id' => $association, 'meeting_id' => $id, 'application_id' => $this->application,
                'recorded_by' => $this->admin->id,
            ]);
        }

        return $id;
    }

    public function test_invalid_inputs_are_generic_and_throttled(): void
    {
        $this->get('/track-application')->assertOk()->assertSee('method="post"', false)
            ->assertSee('name="_token"', false)->assertHeader('Cache-Control', 'no-store, private');
        foreach ([null, ['invalid'], substr($this->number, 0, -33), str_repeat('X', 101), substr($this->number, 0, -1).($this->number[-1] === 'A' ? 'B' : 'A')] as $invalid) {
            $this->postJson('/track-application', ['tracking_number' => $invalid])
                ->assertUnprocessable()->assertExactJson(['message' => 'The tracking number is incorrect.'])
                ->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->postJson('/track-application', ['tracking_number' => $this->number])->assertTooManyRequests();
    }

    public function test_tracking_counts_attendance_before_verification_without_triggering_approval(): void
    {
        $this->meeting(20);
        $this->meeting(31, 'cancelled', false);
        $this->meeting(32, 'scheduled', false, false);
        $this->meeting(33, 'scheduled', false, true, $this->existingAssociation(2)->id);
        $this->meeting(34, 'scheduled', false);
        $this->lookup()->assertJsonPath('status', 'submitted')->assertJsonPath('account_access', 'awaiting_approval')
            ->assertJsonPath('attendance.streak', 0)->assertJsonCount(0, 'attendance.history')
            ->assertJsonCount(1, 'attendance.upcoming')->assertJsonPath('attendance.upcoming.0.title', 'Meeting 34');
        foreach ([22, 23, 24] as $minute) {
            $this->meeting($minute);
            $this->lookup()->assertJsonPath('attendance.streak', $minute - 21)->assertJsonPath('status', 'submitted');
        }
        app(MembershipApplications::class)->verify($this->officer, $this->application, []);
        $this->lookup()->assertJsonPath('status', 'approved')->assertJsonPath('account_access', 'claimable')
            ->assertJsonPath('attendance.streak', 3)->assertJsonCount(0, 'attendance.upcoming');
    }

    public function test_pending_gap_before_the_display_window_pauses_progress_and_verification(): void
    {
        DB::table('membership_applications')->where('id', $this->application)->update([
            'submitted_at' => '2026-11-28T00:10:00+08:00',
        ]);
        $this->meeting(11);
        $gap = $this->meeting(12, 'scheduled');
        foreach (range(13, 24) as $minute) {
            $this->meeting($minute);
        }
        $this->lookup()->assertJsonCount(10, 'attendance.history')
            ->assertJsonPath('attendance.pending', true)->assertJsonPath('attendance.streak', 1);
        $this->actingAs($this->officer)->get('/field-officer/member-applications')
            ->assertOk()->assertSee('Pending Finalization')->assertSee('1 of 3 qualifying meetings');
        $result = app(MembershipApplications::class)->verify($this->officer, $this->application, []);
        $this->assertSame('verified', $result['status']);
        $this->assertDatabaseHas('membership_applications', ['id' => $this->application, 'membership_id' => null]);
        DB::table('association_meetings')->where('id', $gap)->update(['status' => 'cancelled']);
        $this->lookup()->assertJsonPath('attendance.pending', false)->assertJsonPath('attendance.streak', 3);
    }

    public function test_verification_pending_finalization_and_misses_follow_the_same_streak(): void
    {
        app(MembershipApplications::class)->verify($this->officer, $this->application, []);
        $this->meeting(22);
        $this->meeting(23, 'cancelled', false);
        $this->meeting(24, 'finalized', false, false);
        $this->lookup()->assertJsonPath('status', 'verified')->assertJsonPath('attendance.streak', 1)
            ->assertJsonCount(1, 'attendance.history');
        $pending = $this->meeting(25, 'scheduled');
        $this->lookup()->assertJsonPath('attendance.streak', 1)->assertJsonPath('attendance.pending', true)->assertJsonPath('attendance.history.0.outcome', 'pending');
        DB::table('association_meetings')->where('id', $pending)->update([
            'status' => 'finalized', 'finalized_at' => '2026-11-28T00:30:00+08:00', 'finalized_by' => $this->admin->id,
        ]);
        $this->lookup()->assertJsonPath('attendance.streak', 2);
        $this->meeting(26, 'finalized', false);
        $this->lookup()->assertJsonPath('attendance.streak', 0)->assertJsonPath('attendance.history.0.outcome', 'missed');
        $this->meeting(27);
        $this->lookup()->assertJsonPath('attendance.streak', 1);
    }

    public function test_late_cancellation_and_backdated_scheduling_do_not_rewrite_a_completed_decision(): void
    {
        $pending = $this->meeting(22, 'scheduled');
        DB::table('membership_applications')->where('id', $this->application)->update([
            'status' => 'declined', 'decided_by' => $this->admin->id, 'decided_at' => '2026-11-28T00:25:00+08:00',
            'decline_reason' => 'Private reason',
        ]);
        $before = $this->lookup()->json('attendance');
        DB::table('association_meetings')->where('id', $pending)->update([
            'status' => 'cancelled', 'updated_at' => '2026-11-28T00:26:00+08:00',
        ]);
        DB::table('association_meetings')->where('id', $this->meeting(23))->update([
            'created_at' => '2026-11-28T00:27:00+08:00',
        ]);
        $this->assertSame($before, $this->lookup()->assertDontSee('Private reason')->json('attendance'));
    }

    public function test_decision_freezes_history_and_never_exposes_staff_notes(): void
    {
        $this->meeting(22);
        $this->meeting(26);
        DB::table('membership_applications')->where('id', $this->application)->update([
            'status' => 'declined', 'decided_by' => $this->admin->id, 'decided_at' => '2026-11-28T00:25:00+08:00',
            'decline_reason' => 'Confidential reviewer note',
        ]);
        $this->lookup()->assertJsonPath('status', 'declined')->assertJsonPath('account_access', 'unavailable')
            ->assertDontSee('Confidential')->assertJsonCount(1, 'attendance.history')
            ->assertJsonPath('attendance.history.0.outcome', 'pending')->assertJsonPath('attendance.streak', 0);
    }

    public function test_membership_email_notices_do_not_disclose_review_reasons_or_allow_mailbox_changes(): void
    {
        $service = app(MembershipApplications::class);
        $service->verify($this->officer, $this->application, []);
        $service->decide($this->officer, $this->application, [
            'decision' => 'returned', 'revision' => 1, 'decline_reason' => 'Private correction',
        ]);
        $context = $this->lookup()->json('context');
        $this->post(route('applicant.send'), ['action' => 'correct', 'context' => $context])->assertRedirect();
        preg_match('/\b\d{8}\b/', Mail::sent(AccountMessage::class)->last()->messageText, $match);
        $this->post(route('applicant.confirm'), ['code' => $match[0], 'version' => session('applicant_code.version')])->assertRedirect();
        $this->postJson(route('applicant.correct'), ['version' => session('applicant_access.version'),
            'email' => 'other@example.test', 'contact_email' => 'other@example.test'])->assertJsonValidationErrors(['email', 'contact_email']);
        $this->assertDatabaseHas('membership_applications', ['id' => $this->application, 'contact_email' => 'private@example.test']);
        Mail::assertSentCount(3);
        foreach (['Membership application verified', 'Your membership application needs corrections'] as $heading) {
            Mail::assertSent(AccountMessage::class, fn ($mail) => $mail->heading === $heading
                && $mail->hasTo('private@example.test') && ! str_contains($mail->messageText, 'Private correction')
                && $mail->link === route('public.application.tracking'));
        }
    }

    private function approvedMember(): string
    {
        foreach ([22, 23, 24] as $minute) {
            $this->meeting($minute);
        }
        app(MembershipApplications::class)->verify($this->officer, $this->application, []);

        Mail::assertSentCount(1);
        Mail::assertSent(AccountMessage::class, fn ($mail) => $mail->heading === 'Membership application approved'
            && $mail->hasTo('private@example.test') && ! str_contains($mail->messageText, $this->number));
        Mail::fake();

        return DB::table('membership_applications')->where('id', $this->application)->value('membership_id');
    }

    private function rosterDetails(): array
    {
        return [
            'association_id' => $this->association, 'first_name' => 'Tracking', 'last_name' => 'Applicant',
            'birth_date' => '1990-04-15', 'email' => 'private@example.test',
        ];
    }

    public function test_approval_then_email_activation_opens_only_the_authorized_workspace(): void
    {
        $this->post(route('account.signup.store'), $this->rosterDetails())->assertSessionHasErrors('activation');
        $member = $this->approvedMember();
        $this->assertTrue(Str::isUuid($member));
        $this->assertGuest();
        $this->lookup()->assertJsonPath('account_access', 'claimable')->assertJsonPath('account_linked', false);
        $this->post(route('account.signup.store'), $this->rosterDetails())->assertSessionHasNoErrors();
        $this->get(route('account.signup'))->assertSee('pr***@example.test')->assertDontSee('private@example.test');
        $credentials = ['channel' => 'email', 'password' => 'synthetic-member-password'];
        $this->post(route('account.signup.code.send'), $credentials)->assertSessionHasErrors('password');
        Mail::assertNothingSent();
        $this->post(route('account.signup.code.send'), $credentials + ['password_confirmation' => $credentials['password']])
            ->assertSessionHasNoErrors();
        $challenge = session('membership_activation');
        $this->assertTrue(Hash::check($credentials['password'], $challenge['password_hash']));
        preg_match('/\b\d{6}\b/', Mail::sent(AccountMessage::class)->sole()->messageText, $match);
        $session = session()->getId();
        $this->post(route('account.signup.code.verify'), ['code' => $match[0]])
            ->assertRedirect(route('member.index'))->assertSessionMissing('membership_activation');
        Mail::assertSent(AccountMessage::class, fn ($mail) => $mail->heading === 'Your AssocMap account is active'
            && $mail->hasTo('private@example.test'));
        $this->assertNotSame($session, session()->getId());
        $owner = User::where('email', 'private@example.test')->sole();
        $this->assertAuthenticatedAs($owner);
        $this->lookup()->assertJsonPath('account_access', 'active')->assertJsonPath('account_linked', true);
        $this->get(route('member.index'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/admin')->assertForbidden();
        $this->get('/field-officer/member-applications')->assertForbidden();
        $this->assertFalse(Gate::forUser($owner)->allows('act-as-association-officer', [$this->association, 'president']));
        $this->post('/logout');
        $this->withSession(['membership_activation' => $challenge])->post(route('account.signup.code.verify'), ['code' => $match[0]])
            ->assertSessionHasErrors('activation');
        $this->assertGuest();
        $row = DB::table('memberships')->where('association_id', $this->association)->sole();
        $this->assertSame([$member, $owner->id], [$row->id, $row->user_id]);
    }

    public function test_existing_member_signs_in_and_confirms_the_queued_link_without_replacing_history(): void
    {
        $member = $this->approvedMember();
        $owner = User::factory()->create(['email' => 'private@example.test', 'password' => Hash::make('synthetic-login')]);
        DB::table('memberships')->where('id', $member)->update(['fishr_number' => 'TEST-RETURNING']);
        $former = UuidRecord::insert(DB::table('memberships'), [
            'user_id' => $owner->id, 'association_id' => $this->existingAssociation(2)->id,
            'fishr_number' => 'TEST-RETURNING',
            'first_name' => 'Tracking', 'last_name' => 'Applicant', 'birth_date' => '1990-04-15',
            'identity_key' => DB::table('memberships')->where('id', $member)->value('identity_key'),
            'joined_on' => '2025-01-01', 'ended_on' => '2026-11-27',
        ]);
        $this->lookup()->assertJsonPath('account_access', 'linkable')->assertJsonPath('account_linked', false);
        $this->post(route('account.signup.store'), $this->rosterDetails())->assertSessionHasErrors('activation');
        $this->get(route('account.login', ['link_membership' => 1]))->assertSee('name="link_membership"', false);
        $this->post(route('login.store'), ['link_membership' => '1', 'email' => $owner->email, 'password' => 'incorrect'])
            ->assertRedirect(route('account.login', ['link_membership' => 1]));
        $this->post(route('login.store'), ['link_membership' => '1', 'email' => $owner->email, 'password' => 'synthetic-login'])
            ->assertRedirect(route('account.signup'));
        $this->lookup()->assertJsonPath('account_access', 'linkable');
        $this->get(route('account.signup'))->assertOk()->assertSee('Submit claim');
        Mail::fake();
        $queue = 'link-'.Str::uuid();
        config(['queue.default' => 'database', 'queue.connections.database.queue' => $queue]);
        $this->post(route('account.signup.store'), $this->rosterDetails())->assertSessionHasNoErrors();
        $payload = DB::table('jobs')->where('queue', $queue)->sole()->payload;
        $this->assertFalse(str_contains($payload, $owner->email) || str_contains($payload, '/account/claims/'));
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => $queue, '--once' => true])->assertSuccessful();
        $link = Mail::sent(AccountMessage::class)->sole()->link;
        $this->post($link)->assertRedirect(route('member.index'));
        $this->post($link)->assertNotFound();
        $this->lookup()->assertJsonPath('account_access', 'active');
        $this->get(route('member.index'))->assertOk();
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => $owner->id]);
        $this->assertDatabaseHas('memberships', ['id' => $former, 'user_id' => $owner->id, 'ended_on' => '2026-11-27']);
        $this->assertSame(1, User::where('email', $owner->email)->count());
    }

    public function test_an_unrelated_account_or_staff_cannot_claim_an_approved_roster(): void
    {
        $member = $this->approvedMember();
        foreach ([$this->officer, $this->admin, User::factory()->create()] as $actor) {
            $this->actingAs($actor)->lookup()->assertJsonPath('account_access', 'unavailable');
            $this->post(route('account.signup.store'), $this->rosterDetails())->assertRedirect();
        }
        Mail::assertNothingSent();
        $this->assertDatabaseHas('memberships', ['id' => $member, 'user_id' => null]);
    }

    public function test_membership_email_replacement_verification_is_separate_and_does_not_edit_application(): void
    {
        $member = $this->approvedMember();
        $this->post(route('account.signup.store'), $this->rosterDetails())->assertSessionHasNoErrors();
        $this->get(route('account.signup'))->assertSee('Verify the new sign-in email');
        $email = ['email' => 'newmail@example.test'];
        $data = $email + ['contacts_unavailable' => '1', 'password' => 'synthetic-member-password',
            'password_confirmation' => 'synthetic-member-password'];
        $this->postJson(route('account.signup.manual'), $data)->assertJsonValidationErrors('email');
        $this->postJson(route('account.replacement.send'), $email)->assertNoContent();
        preg_match('/\b\d{8}\b/', Mail::sent(AccountMessage::class)->sole()->messageText, $code);
        $this->postJson(route('account.replacement.verify'), $email + ['code' => $code[0]])->assertNoContent();
        $this->postJson(route('account.signup.manual'), ['email' => 'different@example.test'] + $data)->assertJsonValidationErrors('email');
        $this->post(route('account.signup.manual'), $data)->assertRedirect(route('account.login'))->assertSessionMissing('activation_email');
        $this->assertDatabaseHas('membership_activations', ['membership_id' => $member, 'pending_approval' => true]);
        $this->assertDatabaseHas('membership_applications', ['id' => $this->application, 'contact_email' => 'private@example.test']);
    }

    public function test_tracking_follows_manual_rejection_resubmission_and_approval(): void
    {
        $member = $this->approvedMember();
        foreach (['reject', 'approve'] as $decision) {
            $this->post(route('account.signup.store'), $this->rosterDetails())->assertSessionHasNoErrors();
            $this->withSession(MembershipEmailFixture::replacement('replacement@example.test'));
            $this->post(route('account.signup.manual'), [
                'email' => 'replacement@example.test', 'contacts_unavailable' => '1',
                'password' => 'synthetic-member-password', 'password_confirmation' => 'synthetic-member-password',
            ])->assertRedirect(route('account.login'));
            $this->lookup()->assertJsonPath('account_access', 'pending_review')->assertJsonPath('account_linked', false);
            $request = ['request_id' => DB::table('membership_activations')->where('membership_id', $member)->value('request_id')];
            $this->actingAs($this->admin)->post(route('admin.claims.activations.'.$decision, $member), $request)->assertRedirect();
            $this->post('/logout');
            $this->lookup()->assertJsonPath('account_access', $decision === 'approve' ? 'active' : 'claimable');
        }
    }

    public function test_linked_user_must_be_approved_active_and_verified_and_lookup_is_read_only(): void
    {
        $member = $this->approvedMember();
        $user = User::factory()->unverified()->create(['status' => AccountStatus::Invited]);
        DB::table('memberships')->where('id', $member)->update(['user_id' => $user->id]);
        DB::table('membership_activations')->insert([
            'membership_id' => $member, 'user_id' => $user->id, 'stage' => 'manual', 'pending_approval' => true,
            'request_id' => Str::uuid7(), 'sent_at' => now(), 'expires_at' => now()->addHour(),
        ]);
        DB::enableQueryLog();
        $this->lookup()->assertJsonPath('account_access', 'pending_review')->assertJsonPath('account_linked', false);
        foreach (DB::getQueryLog() as $query) {
            $this->assertMatchesRegularExpression('/^select /i', $query['query']);
        }
        DB::disableQueryLog();
        DB::table('membership_activations')->where('membership_id', $member)->update([
            'pending_approval' => false, 'approved_by' => $this->admin->id,
        ]);
        $user->forceFill(['status' => AccountStatus::Active])->save();
        $this->lookup()->assertJsonPath('account_access', 'unavailable');
        $user->forceFill(['roster_identity_verified_at' => now()])->save();
        $this->lookup()->assertJsonPath('account_access', 'active')->assertJsonPath('account_linked', true);
        $user->forceFill(['status' => AccountStatus::Suspended])->save();
        $this->lookup()->assertJsonPath('account_access', 'unavailable')->assertJsonPath('account_linked', false);
        Mail::assertNothingSent();
    }

    public function test_archived_association_cannot_offer_a_claim(): void
    {
        $this->approvedMember();
        $this->lookup()->assertJsonPath('account_access', 'claimable');
        DB::table('associations')->where('id', $this->association)->update(['archived_at' => now()]);
        $this->lookup()->assertJsonPath('account_access', 'unavailable');
    }
}
