<?php

namespace Tests\ProjectPhase2A;

use App\Mail\AccountMessage;
use App\Models\Membership;
use App\Models\User;
use App\Services\FieldOfficerInvitations;
use App\Services\MembershipApplications;
use App\Services\MembershipClaims;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait RemainingLifecycleScenarios
{
    private function lifecycleApplicant(): string
    {
        $this->association->forceFill(['membership_applications_open' => true])->save();
        $id = app(MembershipApplications::class)->submit($this->association->id, [
            'first_name' => 'Test', 'last_name' => 'Returning', 'birth_date' => '1985-01-01', 'contact_email' => 'returning@example.test',
            'tracking_number' => 'AM-TR-20261226-000001', 'tracking_access_hash' => bcrypt(str_repeat('A', 32)),
        ])['id'];
        DB::table('membership_applications')->where('id', $id)->update(['submitted_at' => now()->subDays(8)]);

        return $id;
    }

    public function test_remaining_returning_owner_needs_both_proofs_and_keeps_suspension(): void
    {
        $owner = User::factory()->create(['password' => bcrypt('original password'), 'membership_access_revoked_at' => now(), 'status' => 'suspended']);
        $prior = $this->membershipRecord($this->membershipOtherAssociation(), ['user_id' => $owner->id, 'joined_on' => $this->yesterday, 'ended_on' => $this->today, 'first_name' => 'Test', 'last_name' => 'Returning']);
        $id = $this->lifecycleApplicant();
        foreach ([3, 2, 1] as $day) {
            $this->membershipMeeting([$id], $day, true);
        }
        $this->assertSame('approved', app(MembershipApplications::class)->verify($this->fo, $id, [])['status']);
        $member = Membership::findOrFail(DB::table('membership_applications')->where('id', $id)->value('membership_id'));
        $data = ['email' => $owner->email, 'birth_date' => '1985-01-01', 'tracking_number' => 'AM-TR-20261226-000001-'.str_repeat('A', 32), 'password' => 'original password'];
        $url = route('account.return');
        $this->postJson($url, ['password' => 'wrong'] + $data)->assertUnprocessable();
        $this->postJson($url, ['birth_date' => '1984-01-01'] + $data)->assertUnprocessable();
        $this->assertNull($member->fresh()->user_id);
        $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($owner->id, $member->fresh()->user_id);
        $this->assertSame($owner->id, $prior->fresh()->user_id);
        $this->assertNull($owner->fresh()->membership_access_revoked_at);
        $this->assertFalse($owner->fresh()->is_active);
        $this->postJson($url, $data)->assertUnprocessable();
    }

    private function applicantGrant(string $id): array
    {
        $app = DB::table('membership_applications')->find($id);

        return ['id' => $id, 'association' => $app->association_id, 'revision' => $app->revision, 'status' => $app->status,
            'version' => (string) Str::uuid(), 'receipt' => $app->tracking_access_hash, 'expires' => now()->addMinutes(5)->timestamp];
    }

    public function test_remaining_correction_proof_and_reverification_retains_attendance(): void
    {
        $id = $this->lifecycleApplicant();
        config(['filesystems.private_uploads' => 'local']);
        Storage::fake('local');
        $details = ['municipality_id' => $this->barangay->municipality_id, 'id_type' => 'PhilSys ID', 'barangay_id' => $this->barangay->id];
        DB::table('membership_applications')->where('id', $id)->update([
            'encrypted_details' => Crypt::encryptString(json_encode($details)),
            'encrypted_documents' => Crypt::encryptString('[]')]);
        $decision = ['decision' => 'returned', 'revision' => 0, 'decline_reason' => 'Replace address'];
        $url = route('membership-applications.review-decision', $id);
        $this->actingAs($this->formerFo)->postJson($url, $decision)->assertNotFound();
        $this->actingAs($this->fo)->postJson($url, $decision)->assertOk();
        $this->postJson($url, $decision)->assertConflict();
        foreach ([3, 2, 1] as $day) {
            $this->membershipMeeting([$id], $day, true);
        }
        app(MembershipApplications::class)->recheckVerified($this->association->id, $this->fo);
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'returned']);
        $grant = $this->applicantGrant($id);
        $data = ['version' => $grant['version'], 'same_person' => 1, 'mobile' => '09123456789', 'address' => 'Corrected', 'livelihood' => 'Fish', 'sex' => 'Male', 'barangay_id' => $this->barangay->id];
        $this->postJson(route('applicant.correct'), $data)->assertForbidden();
        $this->withSession(['applicant_access' => $grant])->get(route('applicant.show'))->assertOk()->assertSee('Replace address');
        $this->postJson(route('applicant.correct'), $data + ['last_name' => 'Other'])->assertUnprocessable();
        $pdf = "%PDF-1.4\nSynthetic correction\n%%EOF";
        $identity = ['first_name' => 'Test', 'last_name' => 'Returning', 'birth_date' => '1985-01-02'];
        $this->postJson(route('applicant.correct'), $data + ['identity' => ['birth_date' => now()->toDateString()] + $identity])->assertUnprocessable();
        $this->post(route('applicant.correct'), $data + ['identity' => $identity, 'residency' => UploadedFile::fake()->createWithContent('corrected.pdf', $pdf)])->assertSessionHasNoErrors()->assertRedirect();
        $url = route('membership-applications.document', [$id, 0]);
        $this->get($url)->assertOk()->assertContent($pdf);
        $this->actingAs($this->formerFo)->get($url)->assertNotFound();
        $this->actingAs($this->fo);
        $this->postJson(route('membership-applications.verify', $id), ['verified' => 1, 'revision' => 0])->assertConflict();
        $verify = route('membership-applications.verify', $id);
        $this->get(route('membership-applications.review', $id))->assertOk()->assertSee('original applicant');
        $this->postJson($verify, ['verified' => 1, 'revision' => 2])->assertUnprocessable();
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'submitted', 'birth_date' => '1985-01-01']);
        $this->postJson($verify, ['verified' => 1, 'revision' => 2, 'same_identity_reviewed' => 1])->assertOk()->assertJsonPath('status', 'approved');
        $this->assertDatabaseHas('memberships', ['id' => DB::table('membership_applications')->where('id', $id)->value('membership_id'), 'birth_date' => '1985-01-02']);
        $this->assertDatabaseHas('account_lifecycle_events', ['application_id' => $id, 'action' => 'same_applicant_confirmed', 'actor_id' => $this->fo->id]);
    }

    public function test_remaining_officer_formatting_requires_justification_and_preserves_identity(): void
    {
        $id = $this->lifecycleApplicant();
        $url = route('membership-applications.verify', $id);
        $format = ['first_name' => 'TEST', 'last_name' => 'Returning'];
        $data = ['verified' => 1, 'revision' => 0, 'format' => $format];
        $this->actingAs($this->fo)->postJson($url, $data)->assertUnprocessable();
        $data['format_reason'] = 'Match capitalization on ID';
        $this->postJson($url, ['format' => ['last_name' => 'Different'] + $format] + $data)->assertUnprocessable();
        $this->assertDatabaseMissing('account_lifecycle_events', ['application_id' => $id, 'action' => 'application_formatted']);
        $this->postJson($url, $data)->assertOk();
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'first_name' => 'TEST', 'revision' => 1]);
        $this->assertDatabaseHas('account_lifecycle_events', ['application_id' => $id, 'action' => 'application_formatted', 'reason' => $data['format_reason']]);
    }

    public function test_remaining_receipt_requires_proof_and_invalidates_old_number(): void
    {
        $id = $this->lifecycleApplicant();
        $this->get(route('applicant.show'))->assertOk();
        $this->postJson(route('applicant.confirm'), ['code' => '12345678'])->assertUnprocessable();
        Mail::fake();
        $this->post(route('applicant.send'), ['email' => 'returning@example.test', 'last_name' => 'Returning',
            'birth_date' => '1985-01-01', 'association' => $this->association->name])->assertSessionHasNoErrors();
        $challenge = session('applicant_code');
        $this->assertSame($id, $challenge['id']);
        $message = Mail::sent(AccountMessage::class)->sole()->messageText;
        $this->assertSame(1, preg_match('/\d{8}/', $message, $code));
        $this->post(route('applicant.confirm'), ['code' => $code[0]])->assertSessionHasNoErrors()->assertRedirect();
        $grant = session('applicant_access');
        $data = ['action' => 'receipt', 'confirm' => 1, 'version' => $grant['version']];
        $this->post(route('applicant.act'), $data)->assertOk()->assertSee('Save this replacement');
        $this->withSession(['applicant_code' => $challenge])->postJson(route('applicant.confirm'), ['code' => $code[0]])->assertUnprocessable();
        $this->withSession(['applicant_access' => $grant])->postJson(route('applicant.act'), $data)->assertConflict();
        $this->get(route('applicant.show'))->assertRedirect(route('applicant.show'))->assertSessionMissing('applicant_access');
        $this->postJson(route('public.application.tracking.lookup'), ['tracking_number' => 'AM-TR-20261226-000001-'.str_repeat('A', 32)])->assertUnprocessable();
    }

    public function test_remaining_withdrawal_reapplication_and_archive_locks(): void
    {
        $id = $this->lifecycleApplicant();
        $this->membershipMeeting([$id], 1, true);
        $data = ['first_name' => 'Test', 'last_name' => 'Returning', 'birth_date' => '1985-01-01', 'contact_email' => 'other@example.test'];
        $service = app(MembershipApplications::class);
        $this->membershipValidation(fn () => $service->submit($this->association->id, $data), 'application');
        try {
            DB::transaction(fn () => DB::table('associations')->where('id', $this->association->id)->update(['archived_at' => now()]));
            $this->fail('Unresolved applications must block archival');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }
        $grant = $this->applicantGrant($id);
        $payload = ['version' => $grant['version'], 'action' => 'withdraw', 'confirm' => 1];
        $this->postJson(route('applicant.act'), $payload)->assertForbidden();
        $this->withSession(['applicant_access' => $grant])->post(route('applicant.act'), $payload)->assertOk();
        $this->withSession(['applicant_access' => $grant])->postJson(route('applicant.act'), $payload)->assertConflict();
        $data['contact_email'] = 'returning@example.test';
        $fresh = $service->submit($this->association->id, $data)['id'];
        $this->assertSame(0, $service->fieldOfficerReview($this->fo, $fresh)->attendance_streak);
        $this->assertSame(1, DB::table('meeting_attendance')->where('application_id', $id)->count());
        $service->decide($this->fo, $fresh, ['decision' => 'declined', 'revision' => 0, 'decline_reason' => 'Not eligible']);
        $this->assertNotSame($fresh, $service->submit($this->association->id, $data)['id']);
    }

    public function test_remaining_final_attendance_requires_review_and_preserves_grant(): void
    {
        $id = $this->lifecycleApplicant();
        $this->membershipMeeting([$id], 3, true);
        $this->membershipMeeting([$id], 2, true);
        $meeting = $this->membershipMeeting([], 1, true);
        $service = app(MembershipApplications::class);
        $this->assertSame('verified', $service->verify($this->fo, $id, [])['status']);
        $url = route('member.meetings.correction', [$this->association, $meeting]);
        $data = ['application_id' => $id, 'present' => 1, 'reason' => 'Signed register checked'];
        $this->actingAs($this->fo)->postJson($url, $data)->assertForbidden();
        $this->actingAs($this->secretary)->get(route('member.meetings', [$this->association, 'meeting' => $meeting]))->assertOk()->assertSee('Request change to present');
        $this->post($url, $data)->assertRedirect();
        $this->postJson($url, $data)->assertConflict();
        $query = DB::table('attendance_corrections')->where('application_id', $id)->orderByDesc('requested_at');
        $first = $query->first()->id;
        $decide = fn ($key) => route('field-officer.corrections.decide', [$this->association, $key]);
        $approve = ['decision' => 'approved', 'reason' => 'Confirmed'];
        $this->actingAs($this->formerFo)->postJson($decide($first), $approve)->assertNotFound();
        $this->actingAs($this->fo)->get(route('field-officer.corrections', $this->association))->assertOk()->assertSee('Signed register checked');
        $this->post($decide($first), $approve)->assertRedirect();
        $this->postJson($decide($first), $approve)->assertConflict();
        $member = $service->fieldOfficerReview($this->fo, $id)->membership_id;
        $this->assertNotNull($member);
        $this->actingAs($this->secretary)->post($url, ['latest' => $first, 'present' => 0] + $data)->assertRedirect();
        $next = $query->first()->id;
        $this->actingAs($this->fo)->post($decide($next), $approve)->assertRedirect();
        $this->assertSame($member, $query->first()->review_membership_id);
        $this->assertSame(0, $service->fieldOfficerReview($this->fo, $id)->attendance_streak);
        $this->assertDatabaseHas('memberships', ['id' => $member, 'ended_on' => null]);
        $this->post($decide($next), ['decision' => 'reviewed', 'reason' => 'Retain and document'])->assertRedirect();
        $this->assertSame($this->fo->id, $query->first()->reviewed_by);
        $this->actingAs($this->secretary)->post($url, ['latest' => $next] + $data)->assertRedirect();
        $declined = $query->first()->id;
        $this->actingAs($this->fo)->post($decide($declined), ['decision' => 'declined', 'reason' => 'No supporting signature'])->assertRedirect();
        $this->assertSame('declined', $query->first()->decision);
        $this->assertSame(0, $service->fieldOfficerReview($this->fo, $id)->attendance_streak);
        $this->assertDatabaseHas('memberships', ['id' => $member, 'ended_on' => null]);
    }

    public function test_remaining_assisted_recovery_requires_new_mailbox_and_revokes_old_links(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['status' => 'suspended', 'membership_access_revoked_at' => now()]);
        $old = $owner->email;
        $data = ['user_id' => $owner->id, 'identity_checked' => 1, 'reason' => 'Records checked', 'replacement' => 'replacement@example.test'];
        $this->actingAs($this->fo)->postJson(route('admin.recovery'), $data)->assertForbidden();
        $this->actingAs($this->admin)->postJson(route('admin.recovery'), ['user_id' => $this->admin->id] + $data)->assertForbidden();
        $this->post(route('admin.recovery'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($old, $owner->fresh()->email);
        $link = Mail::sent(AccountMessage::class, fn ($mail) => $mail->heading === 'Verify your replacement mailbox')->sole()->link;
        $this->get($link)->assertOk();
        $reset = ['password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password'];
        $this->post($link, $reset)->assertRedirect(route('account.login'));
        $this->post($link, $reset)->assertNotFound();
        $owner->refresh();
        $this->assertSame($data['replacement'], $owner->email);
        $this->assertNotNull($owner->email_verified_at);
        $this->assertFalse($owner->is_active);
        $this->assertNotNull($owner->membership_access_revoked_at);
        $this->assertTrue(Hash::check($reset['password'], $owner->password));
        $this->assertDatabaseHas('account_lifecycle_events', ['actor_id' => $this->admin->id, 'user_id' => $owner->id, 'action' => 'recovery_completed']);
    }

    public function test_remaining_cancel_pending_invalidates_decision_and_preserves_roster(): void
    {
        Mail::fake();
        $member = $this->membershipRecord($this->association);
        $claims = app(MembershipClaims::class);
        $pending = $this->activationFixture($member, 'manual', 'unused@example.test');
        $claims->requestManualActivation($pending, true);
        $data = ['email' => $pending['email'], 'password' => 'synthetic password', 'birth_date' => '1985-01-01', 'reason' => 'Wrong email', 'action' => 'restart'];
        $url = route('recovery.cancelActivation');
        $this->postJson($url, ['password' => 'wrong'] + $data)->assertUnprocessable();
        $this->post($url, $data)->assertRedirect(route('account.signup'));
        $this->assertNull($member->fresh()->user_id);
        $this->assertDatabaseMissing('users', ['email' => $pending['email']]);
        $this->membershipValidation(fn () => $claims->requestManualActivation($pending, true), 'activation');
        $fresh = $this->activationFixture($member->fresh(), 'manual', $pending['email']);
        $claims->requestManualActivation($fresh, true);
        $this->actingAs($this->admin)->postJson(route('admin.claims.activations.approve', $member), ['request_id' => $pending['request_id']])->assertStatus(409);
        $this->post(route('admin.activations.cancel', $member), ['request_id' => $fresh['request_id'], 'reason' => 'Confirmed abandoned', 'identity_checked' => 1])->assertRedirect();
        $this->assertNull($member->fresh()->user_id);
    }

    public function test_remaining_invitation_correction_and_release_only_affect_pending_accounts(): void
    {
        Mail::fake();
        $service = app(FieldOfficerInvitations::class);
        $service->invite($this->admin, 'incorrect@example.test');
        $former = DB::table('field_officer_invitations')->where('email', 'incorrect@example.test')->first();
        $url = route('admin.invitations.correct', $former->id);
        $data = ['email' => 'correct@example.test', 'reason' => 'Typo', 'revision' => 0];
        $this->actingAs($this->fo)->patchJson($url, $data)->assertForbidden();
        $this->actingAs($this->admin)->patch($url, $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->patchJson($url, $data)->assertNotFound();
        $this->assertDatabaseHas('field_officer_invitations', ['id' => $former->id, 'token_hash' => null]);
        $new = DB::table('field_officer_invitations')->where('email', $data['email'])->first();
        $this->assertSame($former->user_id, $new->user_id);
        $this->deleteJson(route('admin.invitations.revoke', $new->id))->assertUnprocessable();
        $this->deleteJson(route('admin.invitations.revoke', $new->id), ['reason' => 'Cancelled', 'revision' => 1])->assertConflict();
        $this->delete(route('admin.invitations.revoke', $new->id), ['reason' => 'Cancelled', 'revision' => 0])->assertRedirect();
        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        $this->assertDatabaseHas('users', ['id' => $former->user_id, 'status' => 'suspended']);
        $service->invite($this->admin, $data['email']);
        $this->assertDatabaseHas('users', ['email' => $data['email'], 'status' => 'invited']);
    }

    public function test_remaining_history_is_atomic_private_and_immutable(): void
    {
        $id = $this->lifecycleApplicant();
        $events = DB::table('account_lifecycle_events')->where('application_id', $id);
        DB::beginTransaction();
        try {
            app(MembershipApplications::class)->decide($this->fo, $id, ['decision' => 'returned', 'revision' => 0, 'decline_reason' => 'Replace photo']);
            $this->assertSame(2, $events->count());
        } finally {
            DB::rollBack();
        }
        $this->assertSame(1, $events->count());
        $this->assertDatabaseHas('membership_applications', ['id' => $id, 'status' => 'submitted', 'revision' => 0]);
        $this->assertStringNotContainsString('example.test', json_encode($events->first()));
        try {
            DB::transaction(fn () => $events->update(['action' => 'changed']));
            $this->fail('Audit entries must be immutable');
        } catch (QueryException $e) {
            $this->assertSame('23514', $e->getCode());
        }
    }

    public function test_remaining_sms_proof_is_distinct_from_replacement_mailbox(): void
    {
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response([], 201)]);
        config(['services.textbee.key' => 'synthetic', 'services.textbee.base_url' => 'https://gateway.example.test']);
        $owner = User::factory()->create(['verified_recovery_phone' => Crypt::encryptString('+639123456789')]);
        $this->post(route('recovery.send'), ['email' => $owner->email])->assertRedirect();
        $sms = Http::recorded()->sole()[0];
        preg_match('/\d{8}/', $sms['message'], $code);
        $this->post(route('recovery.verify'), ['code' => $code[0], 'replacement' => 'second@example.test'])->assertSessionHasNoErrors();
        $this->assertSame($owner->email, $owner->fresh()->email);
        $this->assertNotNull($owner->fresh()->recovery_hash);
        $this->postJson(route('recovery.verify'), ['code' => $code[0], 'replacement' => 'third@example.test'])->assertUnprocessable();
        $link = Mail::sent(AccountMessage::class, fn ($mail) => $mail->heading === 'Verify your replacement mailbox')->sole()->link;
        $owner->forceFill(['access_version' => (string) Str::uuid()])->save();
        $this->post($link, ['password' => 'synthetic replacement', 'password_confirmation' => 'synthetic replacement'])->assertNotFound();
        $this->assertSame($owner->email, $owner->fresh()->email);
    }
}
